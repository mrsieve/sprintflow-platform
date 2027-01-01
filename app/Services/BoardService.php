<?php

namespace App\Services;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\BoardColumn;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BoardService
{
    public function __construct(
        private readonly BacklogService $backlogService
    ) {}

    /**
     * Ensure the four default Kanban board columns exist for the given project.
     * Existing columns (including custom names, positions, or WIP limits) are preserved.
     *
     * @return Collection<int, BoardColumn>
     */
    public function ensureDefaultColumns(Project $project): Collection
    {
        return DB::transaction(function () use ($project): Collection {
            // Lock the project row to serialize lazy or concurrent column provisioning.
            $lockedProject = Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            $existing = BoardColumn::query()
                ->forProject($lockedProject)
                ->ordered()
                ->get();

            $existingStatuses = $existing
                ->map(static fn (BoardColumn $column): string => $column->status->value)
                ->all();

            $occupiedPositions = $existing
                ->pluck('position')
                ->all();

            $createdAny = false;

            foreach (BoardColumn::DEFAULT_COLUMNS as $default) {
                if (in_array($default['status']->value, $existingStatuses, true)) {
                    continue;
                }

                $position = $default['position'];
                while (in_array($position, $occupiedPositions, true)) {
                    $position++;
                }

                $column = new BoardColumn([
                    'name' => $default['name'],
                    'status' => $default['status']->value,
                    'position' => $position,
                    'wip_limit' => $default['wip_limit'],
                ]);
                $column->project_id = $lockedProject->id;
                $column->save();

                $occupiedPositions[] = $position;
                $existingStatuses[] = $default['status']->value;
                $createdAny = true;
            }

            if (! $createdAny && $existing->isNotEmpty()) {
                return $existing;
            }

            return BoardColumn::query()
                ->forProject($lockedProject)
                ->ordered()
                ->get();
        });
    }

    /**
     * Normalize and validate query filters for the Kanban Board page.
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{
     *     search: string,
     *     type: string,
     *     priority: string,
     *     epic: string,
     *     assignee: string
     * }
     */
    public function normalizeFilters(array $rawFilters): array
    {
        $search = is_string($rawFilters['search'] ?? null)
            ? mb_substr(trim($rawFilters['search']), 0, 100)
            : '';

        $type = is_string($rawFilters['type'] ?? null) && in_array($rawFilters['type'], WorkItemType::values(), true)
            ? $rawFilters['type']
            : '';

        $priority = is_string($rawFilters['priority'] ?? null) && in_array($rawFilters['priority'], WorkItemPriority::values(), true)
            ? $rawFilters['priority']
            : '';

        $rawEpic = $rawFilters['epic'] ?? null;
        $epic = '';
        if (is_string($rawEpic)) {
            $trimmedEpic = trim($rawEpic);
            if ($trimmedEpic === 'none' || ctype_digit($trimmedEpic)) {
                $epic = $trimmedEpic;
            }
        }

        $rawAssignee = $rawFilters['assignee'] ?? null;
        $assignee = '';
        if (is_string($rawAssignee)) {
            $trimmedAssignee = trim($rawAssignee);
            if ($trimmedAssignee === 'unassigned' || ctype_digit($trimmedAssignee)) {
                $assignee = $trimmedAssignee;
            }
        }

        return [
            'search' => $search,
            'type' => $type,
            'priority' => $priority,
            'epic' => $epic,
            'assignee' => $assignee,
        ];
    }

    /**
     * Check whether any board filter is currently active.
     *
     * @param  array{search: string, type: string, priority: string, epic: string, assignee: string}  $filters
     */
    public function hasActiveFilters(array $filters): bool
    {
        return $filters['search'] !== ''
            || $filters['type'] !== ''
            || $filters['priority'] !== ''
            || $filters['epic'] !== ''
            || $filters['assignee'] !== '';
    }

    /**
     * Query, summarize, and organize authorized work items into the four Kanban columns.
     *
     * @param  array{search: string, type: string, priority: string, epic: string, assignee: string}  $filters
     * @return array{
     *     columns: list<array{
     *         status: WorkItemStatus,
     *         name: string,
     *         position: int,
     *         items: Collection<int, WorkItem>,
     *         count: int,
     *         total_count: int,
     *         total_points: int
     *     }>,
     *     summary: array{
     *         total: int,
     *         todo: int,
     *         in_progress: int,
     *         review: int,
     *         done: int,
     *         blocked: int,
     *         total_points: int
     *     },
     *     matchingCount: int,
     *     totalBoardCount: int
     * }
     */
    public function getBoardData(User $user, ?Project $currentProject, array $filters): array
    {
        $projectIds = $this->scopedProjectIds($user, $currentProject);

        $columnDefinitions = $this->resolveColumnDefinitions($currentProject);

        $emptySummary = [
            'total' => 0,
            'todo' => 0,
            'in_progress' => 0,
            'review' => 0,
            'done' => 0,
            'blocked' => 0,
            'total_points' => 0,
        ];

        if ($projectIds->isEmpty()) {
            return [
                'columns' => array_map(
                    static fn (array $definition): array => [
                        'status' => $definition['status'],
                        'name' => $definition['name'],
                        'position' => $definition['position'],
                        'items' => collect(),
                        'count' => 0,
                        'total_count' => 0,
                        'total_points' => 0,
                    ],
                    $columnDefinitions
                ),
                'summary' => $emptySummary,
                'matchingCount' => 0,
                'totalBoardCount' => 0,
            ];
        }

        $summary = $this->computeSummary($projectIds);

        $query = WorkItem::query()
            ->whereIn('project_id', $projectIds)
            ->with([
                'project:id,key,name,profile,status,manager_id,product_owner_id',
                'parent:id,project_id,item_key,title,type,status',
                'assignee:id,name,email,role,avatar,is_active',
                'reporter:id,name,email,role,avatar',
            ])
            ->withCount('children');

        $this->applyFilters($query, $filters, $projectIds);

        $matchingItems = $query
            ->orderedForBoard()
            ->get();

        $groupedByStatus = $matchingItems->groupBy(
            static fn (WorkItem $item): string => $item->status->value
        );

        $columns = array_map(
            static function (array $definition) use ($groupedByStatus, $summary): array {
                $status = $definition['status'];
                /** @var Collection<int, WorkItem> $items */
                $items = $groupedByStatus->get($status->value, collect())->values();

                return [
                    'status' => $status,
                    'name' => $definition['name'],
                    'position' => $definition['position'],
                    'items' => $items,
                    'count' => $items->count(),
                    'total_count' => (int) ($summary[$status->value] ?? 0),
                    'total_points' => (int) $items->sum('story_points'),
                ];
            },
            $columnDefinitions
        );

        return [
            'columns' => $columns,
            'summary' => $summary,
            'matchingCount' => $matchingItems->count(),
            'totalBoardCount' => $summary['total'],
        ];
    }

    /**
     * Return Epics available in the filter dropdown within authorized scope.
     *
     * @return Collection<int, WorkItem>
     */
    public function availableEpicsForFilter(User $user, ?Project $currentProject): Collection
    {
        return $this->backlogService->availableEpicsForFilter($user, $currentProject);
    }

    /**
     * Return active users eligible to appear in the assignee filter dropdown.
     *
     * @return Collection<int, User>
     */
    public function availableAssigneesForFilter(User $user, ?Project $currentProject): Collection
    {
        return $this->backlogService->availableAssigneesForFilter($user, $currentProject);
    }

    /**
     * Resolve persisted board columns for a single project, or canonical defaults for All Projects.
     *
     * @return list<array{status: WorkItemStatus, name: string, position: int}>
     */
    private function resolveColumnDefinitions(?Project $currentProject): array
    {
        if ($currentProject === null) {
            return array_map(
                static fn (array $default): array => [
                    'status' => $default['status'],
                    'name' => $default['name'],
                    'position' => $default['position'],
                ],
                BoardColumn::DEFAULT_COLUMNS
            );
        }

        return $this->ensureDefaultColumns($currentProject)
            ->map(static fn (BoardColumn $column): array => [
                'status' => $column->status,
                'name' => $column->name,
                'position' => $column->position,
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, int>
     */
    private function scopedProjectIds(User $user, ?Project $currentProject): Collection
    {
        if ($currentProject !== null) {
            return collect([$currentProject->id]);
        }

        return Project::query()
            ->accessibleBy($user)
            ->pluck('id');
    }

    /**
     * @param  Collection<int, int>  $projectIds
     * @return array{total: int, todo: int, in_progress: int, review: int, done: int, blocked: int, total_points: int}
     */
    private function computeSummary(Collection $projectIds): array
    {
        $row = WorkItem::query()
            ->whereIn('project_id', $projectIds)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as todo', [WorkItemStatus::Todo->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress', [WorkItemStatus::InProgress->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as review', [WorkItemStatus::Review->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as done', [WorkItemStatus::Done->value])
            ->selectRaw('SUM(CASE WHEN is_blocked = 1 THEN 1 ELSE 0 END) as blocked')
            ->selectRaw('COALESCE(SUM(story_points), 0) as total_points')
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'todo' => (int) ($row?->todo ?? 0),
            'in_progress' => (int) ($row?->in_progress ?? 0),
            'review' => (int) ($row?->review ?? 0),
            'done' => (int) ($row?->done ?? 0),
            'blocked' => (int) ($row?->blocked ?? 0),
            'total_points' => (int) ($row?->total_points ?? 0),
        ];
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @param  array{search: string, type: string, priority: string, epic: string, assignee: string}  $filters
     * @param  Collection<int, int>  $projectIds
     */
    private function applyFilters(Builder $query, array $filters, Collection $projectIds): void
    {
        if ($filters['search'] !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filters['search']));
            $pattern = "%{$escaped}%";

            $query->where(static function (Builder $searchQuery) use ($pattern): void {
                $searchQuery->whereRaw("LOWER(item_key) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(description, '')) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        if ($filters['type'] !== '') {
            $query->where('type', $filters['type']);
        }

        if ($filters['priority'] !== '') {
            $query->where('priority', $filters['priority']);
        }

        if ($filters['epic'] === 'none') {
            $query->where('type', '!=', WorkItemType::Epic->value)
                ->whereNull('parent_id');
        } elseif ($filters['epic'] !== '') {
            $epicId = (int) $filters['epic'];
            $validEpicId = WorkItem::query()
                ->whereIn('project_id', $projectIds)
                ->epics()
                ->whereKey($epicId)
                ->value('id');

            if ($validEpicId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(static function (Builder $epicQuery) use ($validEpicId): void {
                    $epicQuery->where('parent_id', $validEpicId)
                        ->orWhereKey($validEpicId);
                });
            }
        }

        if ($filters['assignee'] === 'unassigned') {
            $query->whereNull('assignee_id');
        } elseif ($filters['assignee'] !== '') {
            $query->where('assignee_id', (int) $filters['assignee']);
        }
    }
}
