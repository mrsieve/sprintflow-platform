<?php

namespace App\Services;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BacklogService
{
    /**
     * Supported single-group backlog reordering scopes.
     *
     * @var list<string>
     */
    public const REORDER_SCOPES = [
        'epics',
        'epic_children',
        'standalone',
    ];

    public function __construct(
        private readonly WorkItemService $workItemService,
        private readonly WorkingDayService $workingDayService
    ) {}

    /**
     * Normalize and validate query filters for the Backlog page.
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{
     *     search: string,
     *     type: string,
     *     priority: string,
     *     status: string,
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

        $status = is_string($rawFilters['status'] ?? null) && in_array($rawFilters['status'], WorkItemStatus::values(), true)
            ? $rawFilters['status']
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
            'status' => $status,
            'epic' => $epic,
            'assignee' => $assignee,
        ];
    }

    /**
     * Check whether any backlog filter is currently active.
     *
     * @param  array{search: string, type: string, priority: string, status: string, epic: string, assignee: string}  $filters
     */
    public function hasActiveFilters(array $filters): bool
    {
        return $filters['search'] !== ''
            || $filters['type'] !== ''
            || $filters['priority'] !== ''
            || $filters['status'] !== ''
            || $filters['epic'] !== ''
            || $filters['assignee'] !== '';
    }

    /**
     * Query, summarize, and group authorized backlog work items by Epic.
     *
     * @param  array{search: string, type: string, priority: string, status: string, epic: string, assignee: string}  $filters
     * @return array{
     *     epicGroups: list<array{
     *         epic: WorkItem,
     *         items: Collection<int, WorkItem>,
     *         totalChildrenCount: int,
     *         matchingChildrenCount: int,
     *         totalPoints: int,
     *         matchesEpicDirectly: bool
     *     }>,
     *     standaloneItems: Collection<int, WorkItem>,
     *     summary: array{total: int, epics: int, stories: int, tasks: int, bugs: int, unassigned: int, total_points: int},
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
     *     totalBacklogCount: int
     * }
     */
    public function listBacklogForUser(User $user, ?Project $currentProject, array $filters): array
    {
        $projectIds = $this->scopedProjectIds($user, $currentProject);

        $emptySummary = [
            'total' => 0,
            'epics' => 0,
            'stories' => 0,
            'tasks' => 0,
            'bugs' => 0,
            'unassigned' => 0,
            'total_points' => 0,
        ];

        if ($projectIds->isEmpty()) {
            return [
                'epicGroups' => [],
                'standaloneItems' => collect(),
                'summary' => $emptySummary,
                'blockedAges' => [],
                'matchingCount' => 0,
                'totalBacklogCount' => 0,
            ];
        }

        $summary = $this->computeSummary($projectIds);

        $query = WorkItem::query()
            ->inBacklog()
            ->whereIn('project_id', $projectIds)
            ->with([
                'project:id,key,name,profile,status,manager_id,product_owner_id',
                'parent:id,project_id,item_key,title,type,status',
                'assignee:id,name,email,role,avatar,is_active',
                'reporter:id,name,email,role,avatar',
                'blockedOwner:id,name,email,role,avatar,is_active',
            ])
            ->withCount([
                'children as backlog_children_count' => static fn (Builder $childQuery): Builder => $childQuery->whereNull('sprint_id'),
                'children',
            ]);

        $this->applyFilters($query, $filters, $projectIds);

        $matchingItems = $query
            ->orderedForBacklog()
            ->get();

        $grouped = $this->groupItemsByEpic($matchingItems, $projectIds, $currentProject === null);

        $blockedAgeItems = $matchingItems->concat(
            collect($grouped['epicGroups'])->map(static fn (array $group): WorkItem => $group['epic'])
        )->unique('id')->values();
        $blockedAges = $this->workingDayService->blockedAgeMapForItems($blockedAgeItems);

        return [
            'epicGroups' => $grouped['epicGroups'],
            'standaloneItems' => $grouped['standaloneItems'],
            'summary' => $summary,
            'blockedAges' => $blockedAges,
            'matchingCount' => $matchingItems->count(),
            'totalBacklogCount' => $summary['total'],
        ];
    }

    /**
     * Return Epics available in the filter dropdown within authorized scope.
     *
     * @return Collection<int, WorkItem>
     */
    public function availableEpicsForFilter(User $user, ?Project $currentProject): Collection
    {
        $projectIds = $this->scopedProjectIds($user, $currentProject);

        if ($projectIds->isEmpty()) {
            return collect();
        }

        return WorkItem::query()
            ->whereIn('project_id', $projectIds)
            ->epics()
            ->with(['project:id,key,name'])
            ->select(['id', 'project_id', 'item_number', 'item_key', 'title', 'type'])
            ->orderBy('item_key')
            ->get();
    }

    /**
     * Return active users eligible to appear in the assignee filter dropdown.
     *
     * @return Collection<int, User>
     */
    public function availableAssigneesForFilter(User $user, ?Project $currentProject): Collection
    {
        $projectIds = $this->scopedProjectIds($user, $currentProject);

        if ($projectIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->active()
            ->where(static function (Builder $query) use ($projectIds): void {
                $query->whereHas(
                    'projectMemberships',
                    static fn (Builder $membershipQuery): Builder => $membershipQuery->whereIn('project_id', $projectIds)
                )->orWhereHas(
                    'assignedWorkItems',
                    static fn (Builder $itemQuery): Builder => $itemQuery->whereIn('project_id', $projectIds)
                );
            })
            ->select(['id', 'name', 'email', 'role'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Build a sanitized, authorization-aware JSON payload for the work item detail drawer.
     *
     * @return array<string, mixed>
     */
    public function buildDrawerPayload(User $actor, Project $project, WorkItem $workItem): array
    {
        abort_if(! $workItem->belongsToProject($project), 404);

        $workItem->setRelation('project', $project);
        $workItem->load([
            'parent:id,project_id,item_key,title,type,status',
            'assignee:id,name,email,role,avatar,is_active',
            'reporter:id,name,email,role,avatar',
            'blockedOwner:id,name,email,role,avatar,is_active',
            'statusHistories' => static fn ($query) => $query
                ->with(['changedBy:id,name,email,role,avatar'])
                ->latestFirst()
                ->limit(25),
        ])->loadCount([
            'children',
            'children as backlog_children_count' => static fn (Builder $childQuery): Builder => $childQuery->whereNull('sprint_id'),
        ]);

        $canUpdate = Gate::forUser($actor)->allows('update', $workItem);
        $canTransition = Gate::forUser($actor)->allows('transition', $workItem);
        $canBlock = Gate::forUser($actor)->allows('block', $workItem);
        $canUnblock = Gate::forUser($actor)->allows('unblock', $workItem);
        $canAssign = Gate::forUser($actor)->allows('assign', $workItem);
        $canDelete = Gate::forUser($actor)->allows('delete', $workItem);

        $children = $workItem->isEpic()
            ? $workItem->children()
                ->with(['assignee:id,name,role'])
                ->orderedForBacklog()
                ->get()
                ->map(static fn (WorkItem $child): array => [
                    'id' => $child->id,
                    'item_key' => $child->item_key,
                    'title' => $child->title,
                    'type' => [
                        'value' => $child->type->value,
                        'label' => $child->type->label(),
                    ],
                    'priority' => [
                        'value' => $child->priority->value,
                        'label' => $child->priority->label(),
                    ],
                    'status' => [
                        'value' => $child->status->value,
                        'label' => $child->status->label(),
                    ],
                    'story_points' => $child->story_points,
                    'assignee_name' => $child->assignee?->name,
                    'detail_url' => route('projects.work-items.detail', [$project, $child]),
                ])
                ->values()
                ->all()
            : [];

        $availableEpics = ($canUpdate && ! $workItem->isEpic())
            ? $this->workItemService->availableEpicsForProject($project, $workItem)
                ->map(static fn (WorkItem $epic): array => [
                    'id' => $epic->id,
                    'item_key' => $epic->item_key,
                    'title' => $epic->title,
                ])
                ->values()
                ->all()
            : [];

        $eligibleBlockedOwners = $canBlock
            ? $this->workItemService->eligibleAssigneesForProject($project)
                ->map(static fn (User $member): array => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'role_label' => $member->role->label(),
                ])
                ->values()
                ->all()
            : [];

        return [
            'id' => $workItem->id,
            'item_key' => $workItem->item_key,
            'title' => $workItem->title,
            'description' => $workItem->description,
            'acceptance_criteria' => $workItem->acceptance_criteria,
            'type' => [
                'value' => $workItem->type->value,
                'label' => $workItem->type->label(),
            ],
            'priority' => [
                'value' => $workItem->priority->value,
                'label' => $workItem->priority->label(),
            ],
            'status' => [
                'value' => $workItem->status->value,
                'label' => $workItem->status->label(),
            ],
            'story_points' => $workItem->story_points,
            'estimated_time' => $workItem->formattedEstimatedTime(),
            'due_date' => $workItem->due_date?->format('Y-m-d'),
            'backlog_position' => $workItem->backlog_position,
            'board_position' => $workItem->board_position,
            'in_backlog' => $workItem->sprint_id === null,
            'is_epic' => $workItem->isEpic(),
            'children_count' => (int) $workItem->children_count,
            'started_at' => $workItem->started_at?->format('Y-m-d H:i'),
            'done_at' => $workItem->done_at?->format('Y-m-d H:i'),
            'reopened_count' => (int) $workItem->reopened_count,
            'is_reopened' => $workItem->isReopened(),
            'status_changed_at' => $workItem->status_changed_at?->format('Y-m-d H:i'),
            'card_age' => $this->workingDayService->cardAge($workItem),
            'is_blocked' => $workItem->isBlocked(),
            'blocked_reason' => $workItem->blocked_reason,
            'blocked_at' => $workItem->blocked_at?->format('Y-m-d H:i'),
            'blocked_owner' => $workItem->blockedOwner !== null ? [
                'id' => $workItem->blockedOwner->id,
                'name' => $workItem->blockedOwner->name,
                'email' => $workItem->blockedOwner->email,
                'role_label' => $workItem->blockedOwner->role->label(),
                'initials' => $workItem->blockedOwner->initials(),
            ] : null,
            'blocked_age' => $this->workingDayService->blockedAge($workItem),
            'created_at' => $workItem->created_at?->format('Y-m-d H:i'),
            'updated_at' => $workItem->updated_at?->format('Y-m-d H:i'),
            'status_options' => array_map(
                static fn (WorkItemStatus $status): array => [
                    'value' => $status->value,
                    'label' => $status->label(),
                ],
                WorkItemStatus::cases()
            ),
            'status_history' => $workItem->statusHistories
                ->map(static fn ($history): array => [
                    'id' => $history->id,
                    'from_status' => [
                        'value' => $history->from_status->value,
                        'label' => $history->from_status->label(),
                    ],
                    'to_status' => [
                        'value' => $history->to_status->value,
                        'label' => $history->to_status->label(),
                    ],
                    'changed_by' => $history->changedBy?->name ?? 'Unknown',
                    'changed_at' => $history->changed_at?->format('Y-m-d H:i'),
                ])
                ->values()
                ->all(),
            'project' => [
                'id' => $project->id,
                'key' => $project->key,
                'name' => $project->name,
                'url' => route('projects.show', $project),
            ],
            'parent' => $workItem->parent !== null ? [
                'id' => $workItem->parent->id,
                'item_key' => $workItem->parent->item_key,
                'title' => $workItem->parent->title,
                'status_label' => $workItem->parent->status->label(),
                'detail_url' => route('projects.work-items.detail', [$project, $workItem->parent]),
                'show_url' => route('projects.work-items.show', [$project, $workItem->parent]),
            ] : null,
            'assignee' => $workItem->assignee !== null ? [
                'id' => $workItem->assignee->id,
                'name' => $workItem->assignee->name,
                'email' => $workItem->assignee->email,
                'role_label' => $workItem->assignee->role->label(),
                'initials' => $workItem->assignee->initials(),
            ] : null,
            'reporter' => $workItem->reporter !== null ? [
                'id' => $workItem->reporter->id,
                'name' => $workItem->reporter->name,
                'role_label' => $workItem->reporter->role->label(),
                'initials' => $workItem->reporter->initials(),
            ] : null,
            'children' => $children,
            'available_epics' => $availableEpics,
            'eligible_blocked_owners' => $eligibleBlockedOwners,
            'permissions' => [
                'can_update' => $canUpdate,
                'can_transition' => $canTransition,
                'can_block' => $canBlock,
                'can_unblock' => $canUnblock,
                'can_start_block' => $canBlock && ! $workItem->isDone(),
                'can_assign' => $canAssign,
                'can_delete' => $canDelete,
            ],
            'urls' => [
                'show' => route('projects.work-items.show', [$project, $workItem]),
                'edit' => route('projects.work-items.edit', [$project, $workItem]),
                'delete' => route('projects.work-items.destroy', [$project, $workItem]),
                'parent_update' => route('projects.work-items.parent.update', [$project, $workItem]),
                'transition' => route('projects.work-items.transition', [$project, $workItem]),
                'block' => route('projects.work-items.block', [$project, $workItem]),
                'unblock' => route('projects.work-items.unblock', [$project, $workItem]),
            ],
        ];
    }

    /**
     * Persist a validated backlog order for a single project and group scope.
     *
     * Positions are stored as consecutive 1-indexed integers within the scope,
     * preserving parent_id and leaving 0 available for future top-of-backlog rules.
     *
     * @param  list<int>  $orderedItemIds
     * @return list<array{id: int, backlog_position: int}>
     *
     * @throws ValidationException
     */
    public function reorder(Project $project, string $scope, ?int $parentId, array $orderedItemIds): array
    {
        if (! in_array($scope, self::REORDER_SCOPES, true)) {
            throw ValidationException::withMessages([
                'scope' => 'The selected backlog reorder scope is invalid.',
            ]);
        }

        return DB::transaction(function () use ($project, $scope, $parentId, $orderedItemIds): array {
            // Lock the project row to serialize concurrent backlog reorders.
            $lockedProject = Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            $expectedItems = $this->itemsForReorderScope($lockedProject, $scope, $parentId);
            $expectedById = $expectedItems->keyBy('id');

            $normalizedIds = array_values(array_map('intval', $orderedItemIds));

            if ($normalizedIds === []) {
                throw ValidationException::withMessages([
                    'item_ids' => 'Please provide the ordered list of work items.',
                ]);
            }

            if (count($normalizedIds) !== count(array_unique($normalizedIds))) {
                throw ValidationException::withMessages([
                    'item_ids' => 'Duplicate work items are not allowed in a reorder request.',
                ]);
            }

            $unexpectedIds = array_values(array_diff($normalizedIds, $expectedById->keys()->all()));
            if ($unexpectedIds !== []) {
                throw ValidationException::withMessages([
                    'item_ids' => 'All work items must belong to this project and the selected backlog group.',
                ]);
            }

            $missingIds = array_values(array_diff($expectedById->keys()->all(), $normalizedIds));
            if ($missingIds !== []) {
                throw ValidationException::withMessages([
                    'item_ids' => 'The backlog list is out of date or incomplete. Refresh the page and try again.',
                ]);
            }

            $positions = [];
            foreach ($normalizedIds as $index => $itemId) {
                $position = $index + 1;
                /** @var WorkItem $item */
                $item = $expectedById->get($itemId);

                if ($item->backlog_position !== $position) {
                    $item->forceFill(['backlog_position' => $position])->save();
                }

                $positions[] = [
                    'id' => $itemId,
                    'backlog_position' => $position,
                ];
            }

            return $positions;
        });
    }

    /**
     * Resolve the authoritative set of non-deleted work items in a reorder scope.
     *
     * @return Collection<int, WorkItem>
     *
     * @throws ValidationException
     */
    private function itemsForReorderScope(Project $project, string $scope, ?int $parentId): Collection
    {
        if ($scope === 'epics') {
            if ($parentId !== null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A parent Epic must not be provided for this reorder scope.',
                ]);
            }

            return WorkItem::query()
                ->forProject($project)
                ->epics()
                ->where(static function (Builder $query): void {
                    $query->whereNull('sprint_id')
                        ->orWhereHas(
                            'children',
                            static fn (Builder $childQuery): Builder => $childQuery->whereNull('sprint_id')
                        );
                })
                ->select(['id', 'project_id', 'type', 'parent_id', 'sprint_id', 'backlog_position'])
                ->get();
        }

        if ($scope === 'epic_children') {
            if ($parentId === null) {
                throw ValidationException::withMessages([
                    'parent_id' => 'A parent Epic is required when reordering Epic child items.',
                ]);
            }

            $parent = WorkItem::query()
                ->whereKey($parentId)
                ->select(['id', 'project_id', 'type'])
                ->first();

            if ($parent === null || $parent->project_id !== $project->id || ! $parent->isEpic()) {
                throw ValidationException::withMessages([
                    'parent_id' => 'The selected parent Epic must belong to this project and must not be deleted.',
                ]);
            }

            return WorkItem::query()
                ->forProject($project)
                ->inBacklog()
                ->where('type', '!=', WorkItemType::Epic->value)
                ->where('parent_id', $parentId)
                ->select(['id', 'project_id', 'type', 'parent_id', 'sprint_id', 'backlog_position'])
                ->get();
        }

        if ($parentId !== null) {
            throw ValidationException::withMessages([
                'parent_id' => 'A parent Epic must not be provided for this reorder scope.',
            ]);
        }

        return WorkItem::query()
            ->forProject($project)
            ->inBacklog()
            ->where('type', '!=', WorkItemType::Epic->value)
            ->whereNull('parent_id')
            ->select(['id', 'project_id', 'type', 'parent_id', 'sprint_id', 'backlog_position'])
            ->get();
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
     * @return array{total: int, epics: int, stories: int, tasks: int, bugs: int, unassigned: int, total_points: int}
     */
    private function computeSummary(Collection $projectIds): array
    {
        $row = WorkItem::query()
            ->inBacklog()
            ->whereIn('project_id', $projectIds)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as epics', [WorkItemType::Epic->value])
            ->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as stories', [WorkItemType::Story->value])
            ->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as tasks', [WorkItemType::Task->value])
            ->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as bugs', [WorkItemType::Bug->value])
            ->selectRaw('SUM(CASE WHEN assignee_id IS NULL THEN 1 ELSE 0 END) as unassigned')
            ->selectRaw('COALESCE(SUM(story_points), 0) as total_points')
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'epics' => (int) ($row?->epics ?? 0),
            'stories' => (int) ($row?->stories ?? 0),
            'tasks' => (int) ($row?->tasks ?? 0),
            'bugs' => (int) ($row?->bugs ?? 0),
            'unassigned' => (int) ($row?->unassigned ?? 0),
            'total_points' => (int) ($row?->total_points ?? 0),
        ];
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @param  array{search: string, type: string, priority: string, status: string, epic: string, assignee: string}  $filters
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

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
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

    /**
     * Organize matching backlog items into ordered same-project Epic groups and standalone items.
     *
     * @param  Collection<int, WorkItem>  $matchingItems
     * @param  Collection<int, int>  $projectIds
     * @return array{
     *     epicGroups: list<array{
     *         epic: WorkItem,
     *         items: Collection<int, WorkItem>,
     *         totalChildrenCount: int,
     *         matchingChildrenCount: int,
     *         totalPoints: int,
     *         matchesEpicDirectly: bool
     *     }>,
     *     standaloneItems: Collection<int, WorkItem>
     * }
     */
    private function groupItemsByEpic(Collection $matchingItems, Collection $projectIds, bool $includeProjectKeySort): array
    {
        if ($matchingItems->isEmpty()) {
            return [
                'epicGroups' => [],
                'standaloneItems' => collect(),
            ];
        }

        /** @var array<int, WorkItem> $epicsById */
        $epicsById = [];
        /** @var array<int, bool> $directEpicMatchIds */
        $directEpicMatchIds = [];
        /** @var array<int, Collection<int, WorkItem>> $childrenByEpicId */
        $childrenByEpicId = [];
        $missingParentEpicIds = [];
        $standaloneItems = collect();

        foreach ($matchingItems as $item) {
            if ($item->isEpic()) {
                $epicsById[$item->id] = $item;
                $directEpicMatchIds[$item->id] = true;
                $childrenByEpicId[$item->id] ??= collect();

                continue;
            }

            if ($item->parent_id !== null) {
                $childrenByEpicId[$item->parent_id] ??= collect();
                $childrenByEpicId[$item->parent_id]->push($item);

                if (! isset($epicsById[$item->parent_id])) {
                    $missingParentEpicIds[$item->parent_id] = $item->parent_id;
                }

                continue;
            }

            $standaloneItems->push($item);
        }

        // Load parent Epics for matching children when the Epic itself did not match the active filter.
        $toFetch = array_values(array_diff($missingParentEpicIds, array_keys($epicsById)));
        if ($toFetch !== []) {
            $fetchedEpics = WorkItem::query()
                ->whereIn('project_id', $projectIds)
                ->epics()
                ->whereIn('id', $toFetch)
                ->with([
                    'project:id,key,name,profile,status,manager_id,product_owner_id',
                    'assignee:id,name,email,role,avatar,is_active',
                    'reporter:id,name,email,role,avatar',
                    'blockedOwner:id,name,email,role,avatar,is_active',
                ])
                ->withCount([
                    'children as backlog_children_count' => static fn (Builder $childQuery): Builder => $childQuery->whereNull('sprint_id'),
                    'children',
                ])
                ->get();

            foreach ($fetchedEpics as $epic) {
                $epicsById[$epic->id] = $epic;
            }
        }

        // Any child whose parent is soft-deleted or no longer an Epic in scope falls back to standalone.
        foreach ($childrenByEpicId as $epicId => $items) {
            if (! isset($epicsById[$epicId])) {
                foreach ($items as $orphan) {
                    $standaloneItems->push($orphan);
                }
                unset($childrenByEpicId[$epicId]);
            }
        }

        $epicModels = collect(array_values($epicsById))->sort(
            static function (WorkItem $left, WorkItem $right) use ($includeProjectKeySort): int {
                if ($includeProjectKeySort) {
                    $projectCmp = strcmp((string) ($left->project?->key ?? ''), (string) ($right->project?->key ?? ''));
                    if ($projectCmp !== 0) {
                        return $projectCmp;
                    }
                }

                $leftHasPos = $left->backlog_position !== null ? 0 : 1;
                $rightHasPos = $right->backlog_position !== null ? 0 : 1;
                if ($leftHasPos !== $rightHasPos) {
                    return $leftHasPos <=> $rightHasPos;
                }

                if ($left->backlog_position !== $right->backlog_position) {
                    return ($left->backlog_position ?? 0) <=> ($right->backlog_position ?? 0);
                }

                return $left->item_number <=> $right->item_number;
            }
        )->values();

        $epicGroups = [];
        foreach ($epicModels as $epic) {
            $children = $childrenByEpicId[$epic->id] ?? collect();
            $epicGroups[] = [
                'epic' => $epic,
                'items' => $children->values(),
                'totalChildrenCount' => (int) ($epic->backlog_children_count ?? 0),
                'matchingChildrenCount' => $children->count(),
                'totalPoints' => (int) $children->sum('story_points'),
                'matchesEpicDirectly' => isset($directEpicMatchIds[$epic->id]),
            ];
        }

        return [
            'epicGroups' => $epicGroups,
            'standaloneItems' => $standaloneItems->values(),
        ];
    }
}
