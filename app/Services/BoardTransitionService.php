<?php

namespace App\Services;

use App\Enums\WorkItemStatus;
use App\Models\BoardColumn;
use App\Models\Project;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class BoardTransitionService
{
    public function __construct(
        private readonly BoardService $boardService
    ) {}

    /**
     * Transition or reorder a work item within a project's Kanban board.
     *
     * Runs inside a transaction with a project-level lock so column positions,
     * lifecycle timestamps, reopen counts, and status history remain consistent.
     *
     * @return array{
     *     changed: bool,
     *     status_changed: bool,
     *     work_item: WorkItem,
     *     history: StatusHistory|null,
     *     column_positions: array<string, list<array{id: int, board_position: int}>>,
     *     summary: array{
     *         total: int,
     *         todo: int,
     *         in_progress: int,
     *         review: int,
     *         done: int,
     *         blocked: int,
     *         total_points: int,
     *         column_points: array<string, int>
     *     },
     *     wip: array<string, array{
     *         status: string,
     *         name: string,
     *         limit: int|null,
     *         count: int,
     *         state: 'unlimited'|'ok'|'at_limit'|'exceeded',
     *         is_at_limit: bool,
     *         is_exceeded: bool,
     *         overflow: int
     *     }>,
     *     exceeded_columns: list<array{
     *         status: string,
     *         name: string,
     *         count: int,
     *         limit: int,
     *         overflow: int
     *     }>,
     *     wip_warning: array{
     *         status: string,
     *         name: string,
     *         count: int,
     *         limit: int,
     *         overflow: int,
     *         message: string
     *     }|null
     * }
     *
     * @throws ConflictHttpException
     */
    public function transition(
        User $actor,
        Project $project,
        WorkItem $workItem,
        WorkItemStatus $toStatus,
        ?int $targetPosition = null,
        ?WorkItemStatus $expectedFromStatus = null
    ): array {
        return DB::transaction(function () use (
            $actor,
            $project,
            $workItem,
            $toStatus,
            $targetPosition,
            $expectedFromStatus
        ): array {
            // Serialize concurrent board transitions and reorders per project.
            $lockedProject = Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedItem = WorkItem::query()
                ->forProject($lockedProject)
                ->whereKey($workItem->id)
                ->first();

            if ($lockedItem === null) {
                abort(404);
            }

            $fromStatus = $lockedItem->status;

            if ($expectedFromStatus !== null && $fromStatus !== $expectedFromStatus) {
                throw new ConflictHttpException(
                    "Work item {$lockedItem->item_key} was already moved to {$fromStatus->label()}. Refresh the board and try again."
                );
            }

            if ($fromStatus === $toStatus) {
                return $this->handleSameColumnReorder($lockedProject, $lockedItem, $fromStatus, $targetPosition);
            }

            $now = now();
            $startedAt = $lockedItem->started_at;
            $doneAt = $lockedItem->done_at;
            $reopenedCount = (int) $lockedItem->reopened_count;

            // Follow REQUIREMENTS.md strictly: set started_at only on first entry into In Progress.
            if ($toStatus === WorkItemStatus::InProgress && $startedAt === null) {
                $startedAt = $now;
            }

            if ($toStatus === WorkItemStatus::Done) {
                $doneAt = $now;
            } elseif ($fromStatus === WorkItemStatus::Done) {
                $doneAt = null;
                $reopenedCount++;
            }

            $sourceOthers = $this->orderedColumnItems($lockedProject, $fromStatus, $lockedItem->id);
            $targetOthers = $this->orderedColumnItems($lockedProject, $toStatus, $lockedItem->id);

            $insertIndex = $targetPosition === null
                ? $targetOthers->count()
                : max(0, min($targetPosition, $targetOthers->count()));

            $lockedItem->forceFill([
                'status' => $toStatus->value,
                'started_at' => $startedAt,
                'done_at' => $doneAt,
                'status_changed_at' => $now,
                'reopened_count' => $reopenedCount,
                'board_position' => $insertIndex,
            ])->save();

            $history = new StatusHistory([
                'from_status' => $fromStatus->value,
                'to_status' => $toStatus->value,
                'changed_at' => $now,
            ]);
            $history->work_item_id = $lockedItem->id;
            $history->changed_by = $actor->id;
            $history->save();
            $history->load('changedBy:id,name,email,role,avatar');

            $sourcePositions = $this->reindexColumn($sourceOthers);

            $targetSequence = $targetOthers->values()->all();
            array_splice($targetSequence, $insertIndex, 0, [$lockedItem]);
            $targetPositions = $this->reindexColumn(collect($targetSequence));

            $lockedItem->setRelation('project', $lockedProject);
            $lockedItem->load([
                'parent:id,project_id,item_key,title,type,status',
                'assignee:id,name,email,role,avatar,is_active',
                'reporter:id,name,email,role,avatar',
                'blockedOwner:id,name,email,role,avatar,is_active',
            ]);

            $summary = $this->computeProjectBoardSummary($lockedProject);
            $wipPayload = $this->buildWipPayload($lockedProject, $summary, $toStatus, true);

            return [
                'changed' => true,
                'status_changed' => true,
                'work_item' => $lockedItem,
                'history' => $history,
                'column_positions' => [
                    $fromStatus->value => $sourcePositions,
                    $toStatus->value => $targetPositions,
                ],
                'summary' => $summary,
                'wip' => $wipPayload['wip'],
                'exceeded_columns' => $wipPayload['exceeded_columns'],
                'wip_warning' => $wipPayload['wip_warning'],
            ];
        });
    }

    /**
     * Reorder a work item within its current column without creating status history
     * or altering lifecycle timestamps.
     *
     * @return array{
     *     changed: bool,
     *     status_changed: bool,
     *     work_item: WorkItem,
     *     history: null,
     *     column_positions: array<string, list<array{id: int, board_position: int}>>,
     *     summary: array{
     *         total: int,
     *         todo: int,
     *         in_progress: int,
     *         review: int,
     *         done: int,
     *         blocked: int,
     *         total_points: int,
     *         column_points: array<string, int>
     *     },
     *     wip: array<string, array{
     *         status: string,
     *         name: string,
     *         limit: int|null,
     *         count: int,
     *         state: 'unlimited'|'ok'|'at_limit'|'exceeded',
     *         is_at_limit: bool,
     *         is_exceeded: bool,
     *         overflow: int
     *     }>,
     *     exceeded_columns: list<array{
     *         status: string,
     *         name: string,
     *         count: int,
     *         limit: int,
     *         overflow: int
     *     }>,
     *     wip_warning: null
     * }
     */
    private function handleSameColumnReorder(
        Project $project,
        WorkItem $workItem,
        WorkItemStatus $status,
        ?int $targetPosition
    ): array {
        $columnItems = $this->orderedColumnItems($project, $status);

        if ($targetPosition === null) {
            $workItem->setRelation('project', $project);
            $summary = $this->computeProjectBoardSummary($project);
            $wipPayload = $this->buildWipPayload($project, $summary, $status, false);

            return [
                'changed' => false,
                'status_changed' => false,
                'work_item' => $workItem,
                'history' => null,
                'column_positions' => [
                    $status->value => $this->serializePositions($columnItems),
                ],
                'summary' => $summary,
                'wip' => $wipPayload['wip'],
                'exceeded_columns' => $wipPayload['exceeded_columns'],
                'wip_warning' => null,
            ];
        }

        $currentIds = $columnItems->pluck('id')->all();
        $others = $columnItems->reject(
            static fn (WorkItem $item): bool => $item->id === $workItem->id
        )->values();

        $insertIndex = max(0, min($targetPosition, $others->count()));
        $sequence = $others->all();
        array_splice($sequence, $insertIndex, 0, [$workItem]);
        $sequenceCollection = collect($sequence);
        $newIds = $sequenceCollection->pluck('id')->all();

        $changed = $currentIds !== $newIds;
        $positions = $changed
            ? $this->reindexColumn($sequenceCollection)
            : $this->serializePositions($columnItems);

        $workItem->setRelation('project', $project);
        $summary = $this->computeProjectBoardSummary($project);
        $wipPayload = $this->buildWipPayload($project, $summary, $status, false);

        return [
            'changed' => $changed,
            'status_changed' => false,
            'work_item' => $workItem,
            'history' => null,
            'column_positions' => [
                $status->value => $positions,
            ],
            'summary' => $summary,
            'wip' => $wipPayload['wip'],
            'exceeded_columns' => $wipPayload['exceeded_columns'],
            'wip_warning' => null,
        ];
    }

    /**
     * @return Collection<int, WorkItem>
     */
    private function orderedColumnItems(Project $project, WorkItemStatus $status, ?int $excludeItemId = null): Collection
    {
        return WorkItem::query()
            ->forProject($project)
            ->withStatus($status)
            ->when(
                $excludeItemId !== null,
                static fn ($query) => $query->whereKeyNot($excludeItemId)
            )
            ->select(['id', 'project_id', 'item_number', 'status', 'backlog_position', 'board_position'])
            ->orderedForBoard()
            ->get();
    }

    /**
     * Persist sequential 0-indexed board positions for a column, updating only changed rows
     * without touching lifecycle timestamps.
     *
     * @param  Collection<int, WorkItem>  $items
     * @return list<array{id: int, board_position: int}>
     */
    private function reindexColumn(Collection $items): array
    {
        $positions = [];

        foreach ($items->values() as $index => $item) {
            if ((int) $item->board_position !== $index) {
                $item->timestamps = false;
                $item->forceFill(['board_position' => $index])->saveQuietly();
                $item->timestamps = true;
            }

            $positions[] = [
                'id' => $item->id,
                'board_position' => $index,
            ];
        }

        return $positions;
    }

    /**
     * @param  Collection<int, WorkItem>  $items
     * @return list<array{id: int, board_position: int}>
     */
    private function serializePositions(Collection $items): array
    {
        return $items
            ->values()
            ->map(static fn (WorkItem $item, int $index): array => [
                'id' => $item->id,
                'board_position' => (int) $item->board_position,
            ])
            ->all();
    }

    /**
     * Evaluate column WIP states from authoritative unfiltered project summary counts.
     *
     * @param  array{
     *     total: int,
     *     todo: int,
     *     in_progress: int,
     *     review: int,
     *     done: int,
     *     blocked: int,
     *     total_points: int,
     *     column_points: array<string, int>
     * }  $summary
     * @return array{
     *     wip: array<string, array{
     *         status: string,
     *         name: string,
     *         limit: int|null,
     *         count: int,
     *         state: 'unlimited'|'ok'|'at_limit'|'exceeded',
     *         is_at_limit: bool,
     *         is_exceeded: bool,
     *         overflow: int
     *     }>,
     *     exceeded_columns: list<array{
     *         status: string,
     *         name: string,
     *         count: int,
     *         limit: int,
     *         overflow: int
     *     }>,
     *     wip_warning: array{
     *         status: string,
     *         name: string,
     *         count: int,
     *         limit: int,
     *         overflow: int,
     *         message: string
     *     }|null
     * }
     */
    private function buildWipPayload(
        Project $project,
        array $summary,
        WorkItemStatus $toStatus,
        bool $statusChanged
    ): array {
        $columns = BoardColumn::query()
            ->forProject($project)
            ->ordered()
            ->get();

        if ($columns->count() < count(BoardColumn::DEFAULT_COLUMNS)) {
            $columns = $this->boardService->ensureDefaultColumns($project);
        }

        $wip = [];
        $exceededColumns = [];
        $wipWarning = null;

        foreach ($columns as $column) {
            $statusKey = $column->status->value;
            $count = (int) ($summary[$statusKey] ?? 0);
            $evaluation = $column->wipStatusForCount($count);

            $wip[$statusKey] = array_merge([
                'status' => $statusKey,
                'name' => $column->name,
            ], $evaluation);

            if ($evaluation['is_exceeded'] && $evaluation['limit'] !== null) {
                $exceededColumns[] = [
                    'status' => $statusKey,
                    'name' => $column->name,
                    'count' => $evaluation['count'],
                    'limit' => $evaluation['limit'],
                    'overflow' => $evaluation['overflow'],
                ];

                if ($statusChanged && $column->status === $toStatus) {
                    $wipWarning = [
                        'status' => $statusKey,
                        'name' => $column->name,
                        'count' => $evaluation['count'],
                        'limit' => $evaluation['limit'],
                        'overflow' => $evaluation['overflow'],
                        'message' => "{$column->name} exceeds its WIP limit ({$evaluation['count']}/{$evaluation['limit']}).",
                    ];
                }
            }
        }

        return [
            'wip' => $wip,
            'exceeded_columns' => $exceededColumns,
            'wip_warning' => $wipWarning,
        ];
    }

    /**
     * Compute authoritative board counts and story points per status for the project.
     *
     * @return array{
     *     total: int,
     *     todo: int,
     *     in_progress: int,
     *     review: int,
     *     done: int,
     *     blocked: int,
     *     total_points: int,
     *     column_points: array<string, int>
     * }
     */
    private function computeProjectBoardSummary(Project $project): array
    {
        $row = WorkItem::query()
            ->forProject($project)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as todo', [WorkItemStatus::Todo->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress', [WorkItemStatus::InProgress->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as review', [WorkItemStatus::Review->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as done', [WorkItemStatus::Done->value])
            ->selectRaw('SUM(CASE WHEN is_blocked = 1 THEN 1 ELSE 0 END) as blocked')
            ->selectRaw('COALESCE(SUM(story_points), 0) as total_points')
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN story_points ELSE 0 END), 0) as todo_points', [WorkItemStatus::Todo->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN story_points ELSE 0 END), 0) as in_progress_points', [WorkItemStatus::InProgress->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN story_points ELSE 0 END), 0) as review_points', [WorkItemStatus::Review->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN story_points ELSE 0 END), 0) as done_points', [WorkItemStatus::Done->value])
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'todo' => (int) ($row?->todo ?? 0),
            'in_progress' => (int) ($row?->in_progress ?? 0),
            'review' => (int) ($row?->review ?? 0),
            'done' => (int) ($row?->done ?? 0),
            'blocked' => (int) ($row?->blocked ?? 0),
            'total_points' => (int) ($row?->total_points ?? 0),
            'column_points' => [
                WorkItemStatus::Todo->value => (int) ($row?->todo_points ?? 0),
                WorkItemStatus::InProgress->value => (int) ($row?->in_progress_points ?? 0),
                WorkItemStatus::Review->value => (int) ($row?->review_points ?? 0),
                WorkItemStatus::Done->value => (int) ($row?->done_points ?? 0),
            ],
        ];
    }
}
