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
        private readonly BacklogService $backlogService,
        private readonly WorkingDayService $workingDayService
    ) {}

    /**
     * Ensure the four default Kanban board columns exist for the given project.
     * Existing columns (including custom names, positions, or WIP limits) are preserved.
     *
     * @return Collection<int, BoardColumn>
     */
    public function ensureDefaultColumns(Project $project): Collection
    {
        $existingColumns = BoardColumn::query()
            ->forProject($project)
            ->ordered()
            ->get();

        $defaultStatusValues = array_map(
            static fn (array $default): string => $default['status']->value,
            BoardColumn::DEFAULT_COLUMNS
        );

        $existingStatusValues = $existingColumns
            ->map(static fn (BoardColumn $column): string => $column->status->value)
            ->all();

        if (array_diff($defaultStatusValues, $existingStatusValues) === []) {
            return $existingColumns;
        }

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
     *         id: int|null,
     *         status: WorkItemStatus,
     *         name: string,
     *         position: int,
     *         wip_limit: int|null,
     *         wip: array{
     *             limit: int|null,
     *             count: int,
     *             state: 'unlimited'|'ok'|'at_limit'|'exceeded',
     *             is_at_limit: bool,
     *             is_exceeded: bool,
     *             overflow: int
     *         },
     *         items: Collection<int, WorkItem>,
     *         count: int,
     *         total_count: int,
     *         total_points: int
     *     }>,
     *     exceededColumns: list<array{
     *         status: string,
     *         name: string,
     *         count: int,
     *         limit: int,
     *         overflow: int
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
     *     cardAges: array<int, array{
     *         days: int,
     *         label: string,
     *         long_label: string,
     *         state: 'neutral'|'warning'|'critical',
     *         since: string,
     *         status: string,
     *         status_label: string,
     *         tooltip: string,
     *         aria_label: string
     *     }>,
     *     blockedAges: array<int, array{
     *         days: int,
     *         label: string,
     *         long_label: string,
     *         state: 'blocked'|'critical',
     *         exceeds_attention_threshold: bool,
     *         since: string,
     *         tooltip: string,
     *         aria_label: string
     *     }>,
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
                        'id' => $definition['id'],
                        'status' => $definition['status'],
                        'name' => $definition['name'],
                        'position' => $definition['position'],
                        'wip_limit' => $definition['wip_limit'],
                        'wip' => BoardColumn::evaluateWip(0, $definition['wip_limit']),
                        'items' => collect(),
                        'count' => 0,
                        'total_count' => 0,
                        'total_points' => 0,
                    ],
                    $columnDefinitions
                ),
                'exceededColumns' => [],
                'summary' => $emptySummary,
                'cardAges' => [],
                'blockedAges' => [],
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
                'blockedOwner:id,name,email,role,avatar,is_active',
            ])
            ->withCount('children');

        $this->applyFilters($query, $filters, $projectIds);

        $matchingItems = $query
            ->orderedForBoard()
            ->get();

        $cardAges = $this->workingDayService->cardAgeMapForItems($matchingItems);
        $blockedAges = $this->workingDayService->blockedAgeMapForItems($matchingItems);

        $groupedByStatus = $matchingItems->groupBy(
            static fn (WorkItem $item): string => $item->status->value
        );

        $exceededColumns = [];

        $columns = array_map(
            static function (array $definition) use ($groupedByStatus, $summary, &$exceededColumns): array {
                $status = $definition['status'];
                /** @var Collection<int, WorkItem> $items */
                $items = $groupedByStatus->get($status->value, collect())->values();
                $totalCount = (int) ($summary[$status->value] ?? 0);
                // Always calculate WIP from the unfiltered project column total.
                $wip = BoardColumn::evaluateWip($totalCount, $definition['wip_limit']);

                if ($wip['is_exceeded'] && $wip['limit'] !== null) {
                    $exceededColumns[] = [
                        'status' => $status->value,
                        'name' => $definition['name'],
                        'count' => $wip['count'],
                        'limit' => $wip['limit'],
                        'overflow' => $wip['overflow'],
                    ];
                }

                return [
                    'id' => $definition['id'],
                    'status' => $status,
                    'name' => $definition['name'],
                    'position' => $definition['position'],
                    'wip_limit' => $definition['wip_limit'],
                    'wip' => $wip,
                    'items' => $items,
                    'count' => $items->count(),
                    'total_count' => $totalCount,
                    'total_points' => (int) $items->sum('story_points'),
                ];
            },
            $columnDefinitions
        );

        return [
            'columns' => $columns,
            'exceededColumns' => $exceededColumns,
            'summary' => $summary,
            'cardAges' => $cardAges,
            'blockedAges' => $blockedAges,
            'matchingCount' => $matchingItems->count(),
            'totalBoardCount' => $summary['total'],
        ];
    }

    /**
     * Atomically update configurable WIP limits for a single project's board columns.
     *
     * @param  array<string, int|string|null>  $limitsByStatus
     * @return Collection<int, BoardColumn>
     */
    public function updateWipLimits(Project $project, array $limitsByStatus): Collection
    {
        return DB::transaction(function () use ($project, $limitsByStatus): Collection {
            $columns = $this->ensureDefaultColumns($project);

            foreach ($columns as $column) {
                $statusKey = $column->status->value;
                if (! array_key_exists($statusKey, $limitsByStatus)) {
                    continue;
                }

                $rawLimit = $limitsByStatus[$statusKey];
                $newLimit = $rawLimit === null ? null : (int) $rawLimit;

                if ($column->wip_limit !== $newLimit) {
                    $column->forceFill(['wip_limit' => $newLimit])->save();
                }
            }

            return $columns->values();
        });
    }

    /**
     * Return per-project exceeded WIP limit alerts across all projects accessible to the user.
     *
     * Uses two grouped queries to prevent N+1 lookups on the All Projects board view.
     *
     * @return list<array{
     *     project_id: int,
     *     project_key: string,
     *     project_name: string,
     *     status: string,
     *     column_name: string,
     *     count: int,
     *     limit: int,
     *     overflow: int
     * }>
     */
    public function projectWipAlertsForUser(User $user): array
    {
        $accessibleProjects = Project::query()
            ->accessibleBy($user)
            ->select(['id', 'key', 'name'])
            ->orderBy('key')
            ->get()
            ->keyBy('id');

        if ($accessibleProjects->isEmpty()) {
            return [];
        }

        $projectIds = $accessibleProjects->keys();

        $columnsByProject = BoardColumn::query()
            ->whereIn('project_id', $projectIds)
            ->orderBy('project_id')
            ->orderBy('position')
            ->get(['id', 'project_id', 'name', 'status', 'position', 'wip_limit'])
            ->groupBy('project_id');

        $effectiveLimitedColumns = collect();

        foreach ($accessibleProjects as $projectId => $project) {
            $projectColumns = $columnsByProject->get($projectId);

            if ($projectColumns !== null && $projectColumns->isNotEmpty()) {
                foreach ($projectColumns as $column) {
                    if ($column->wip_limit !== null) {
                        $effectiveLimitedColumns->push([
                            'project' => $project,
                            'status' => $column->status->value,
                            'column_name' => $column->name,
                            'wip_limit' => $column->wip_limit,
                        ]);
                    }
                }

                continue;
            }

            // Fall back to canonical default WIP limits in memory for legacy projects
            // that have not yet provisioned board_columns rows.
            foreach (BoardColumn::DEFAULT_COLUMNS as $default) {
                if ($default['wip_limit'] !== null) {
                    $effectiveLimitedColumns->push([
                        'project' => $project,
                        'status' => $default['status']->value,
                        'column_name' => $default['name'],
                        'wip_limit' => $default['wip_limit'],
                    ]);
                }
            }
        }

        if ($effectiveLimitedColumns->isEmpty()) {
            return [];
        }

        $targetProjectIds = $effectiveLimitedColumns
            ->map(static fn (array $entry): int => $entry['project']->id)
            ->unique()
            ->values();

        $countsByProjectStatus = WorkItem::query()
            ->whereIn('project_id', $targetProjectIds)
            ->selectRaw('project_id, status, COUNT(*) as item_count')
            ->groupBy('project_id', 'status')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [
                $row->project_id.':'.$row->status->value => (int) $row->item_count,
            ]);

        $alerts = [];

        foreach ($effectiveLimitedColumns as $entry) {
            /** @var Project $project */
            $project = $entry['project'];
            $countKey = $project->id.':'.$entry['status'];
            $count = (int) ($countsByProjectStatus->get($countKey, 0));
            $wip = BoardColumn::evaluateWip($count, $entry['wip_limit']);

            if (! $wip['is_exceeded'] || $wip['limit'] === null) {
                continue;
            }

            $alerts[] = [
                'project_id' => $project->id,
                'project_key' => $project->key,
                'project_name' => $project->name,
                'status' => $entry['status'],
                'column_name' => $entry['column_name'],
                'count' => $wip['count'],
                'limit' => $wip['limit'],
                'overflow' => $wip['overflow'],
            ];
        }

        usort($alerts, static function (array $a, array $b): int {
            $keyCompare = strcmp($a['project_key'], $b['project_key']);
            if ($keyCompare !== 0) {
                return $keyCompare;
            }

            return strcmp($a['column_name'], $b['column_name']);
        });

        return $alerts;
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
     * All Projects intentionally leaves wip_limit null so limits are never aggregated across projects.
     *
     * @return list<array{id: int|null, status: WorkItemStatus, name: string, position: int, wip_limit: int|null}>
     */
    private function resolveColumnDefinitions(?Project $currentProject): array
    {
        if ($currentProject === null) {
            return array_map(
                static fn (array $default): array => [
                    'id' => null,
                    'status' => $default['status'],
                    'name' => $default['name'],
                    'position' => $default['position'],
                    'wip_limit' => null,
                ],
                BoardColumn::DEFAULT_COLUMNS
            );
        }

        return $this->ensureDefaultColumns($currentProject)
            ->map(static fn (BoardColumn $column): array => [
                'id' => $column->id,
                'status' => $column->status,
                'name' => $column->name,
                'position' => $column->position,
                'wip_limit' => $column->wip_limit,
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
                        ->orWhere('id', $validEpicId);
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
