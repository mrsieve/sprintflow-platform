<?php

namespace App\Services;

use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class WorkItemService
{
    public function __construct(
        private readonly WorkItemKeyService $keyService
    ) {}

    /**
     * Return a paginated, eager-loaded list of work items for the given project.
     *
     * @return LengthAwarePaginator<int, WorkItem>
     */
    public function listForProject(Project $project): LengthAwarePaginator
    {
        return WorkItem::query()
            ->forProject($project)
            ->with([
                'parent:id,project_id,item_key,title,type',
                'assignee:id,name,email,role,avatar,is_active',
                'reporter:id,name,email,role,avatar',
            ])
            ->withCount('children')
            ->orderByDesc('item_number')
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * Return recent work items for a project detail summary card.
     *
     * @return Collection<int, WorkItem>
     */
    public function recentForProject(Project $project, int $limit = 5): Collection
    {
        return WorkItem::query()
            ->forProject($project)
            ->with([
                'assignee:id,name,email,role,avatar,is_active',
            ])
            ->orderByDesc('item_number')
            ->limit($limit)
            ->get();
    }

    /**
     * Return aggregate work item counts for a project.
     *
     * @return array{total: int, epics: int, stories: int, tasks: int, bugs: int, unassigned: int}
     */
    public function summaryCountsForProject(Project $project): array
    {
        $row = WorkItem::query()
            ->forProject($project)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as epics', [WorkItemType::Epic->value])
            ->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as stories', [WorkItemType::Story->value])
            ->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as tasks', [WorkItemType::Task->value])
            ->selectRaw('SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as bugs', [WorkItemType::Bug->value])
            ->selectRaw('SUM(CASE WHEN assignee_id IS NULL THEN 1 ELSE 0 END) as unassigned')
            ->first();

        return [
            'total' => (int) ($row?->total ?? 0),
            'epics' => (int) ($row?->epics ?? 0),
            'stories' => (int) ($row?->stories ?? 0),
            'tasks' => (int) ($row?->tasks ?? 0),
            'bugs' => (int) ($row?->bugs ?? 0),
            'unassigned' => (int) ($row?->unassigned ?? 0),
        ];
    }

    /**
     * Return non-deleted Epics in the given project available as parent items.
     *
     * @return Collection<int, WorkItem>
     */
    public function availableEpicsForProject(Project $project, ?WorkItem $exclude = null): Collection
    {
        return WorkItem::query()
            ->forProject($project)
            ->epics()
            ->when(
                $exclude !== null,
                static fn (Builder $query): Builder => $query->whereKeyNot($exclude->id)
            )
            ->select(['id', 'project_id', 'item_number', 'item_key', 'title', 'type'])
            ->orderBy('item_number')
            ->get();
    }

    /**
     * Return active users who hold an explicit membership in the given project.
     *
     * @return Collection<int, User>
     */
    public function eligibleAssigneesForProject(Project $project): Collection
    {
        return User::query()
            ->active()
            ->whereHas(
                'projectMemberships',
                static fn (Builder $query): Builder => $query->where('project_id', $project->id)
            )
            ->select(['id', 'name', 'email', 'role', 'avatar', 'is_active'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Check whether the given user is eligible to be assigned work items in the project.
     */
    public function isEligibleAssignee(Project $project, int $userId): bool
    {
        return User::query()
            ->active()
            ->whereKey($userId)
            ->whereHas(
                'projectMemberships',
                static fn (Builder $query): Builder => $query->where('project_id', $project->id)
            )
            ->exists();
    }

    /**
     * Check whether the given actor can assign work items in the project via WorkItemPolicy.
     */
    public function canAssignInProject(User $actor, Project $project): bool
    {
        $probe = new WorkItem;
        $probe->setRelation('project', $project);

        return Gate::forUser($actor)->allows('assign', $probe);
    }

    /**
     * Check whether assigning $parentId to $workItem would introduce a circular relationship.
     */
    public function wouldCreateCycle(Project $project, WorkItem $workItem, int $parentId): bool
    {
        if ($parentId === $workItem->id) {
            return true;
        }

        $visited = [$workItem->id => true];
        $currentId = $parentId;

        while ($currentId !== null) {
            if (isset($visited[$currentId])) {
                return true;
            }

            $visited[$currentId] = true;

            $current = WorkItem::withTrashed()
                ->where('project_id', $project->id)
                ->whereKey($currentId)
                ->select(['id', 'parent_id'])
                ->first();

            if ($current === null) {
                return false;
            }

            $currentId = $current->parent_id;
        }

        return false;
    }

    /**
     * Create a new work item with an atomic project-scoped key.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(User $actor, Project $project, array $data): WorkItem
    {
        return DB::transaction(function () use ($actor, $project, $data): WorkItem {
            $type = $data['type'] instanceof WorkItemType
                ? $data['type']
                : WorkItemType::from((string) $data['type']);

            $parentId = isset($data['parent_id']) && $data['parent_id'] !== null && $data['parent_id'] !== ''
                ? (int) $data['parent_id']
                : null;

            $this->assertValidParent($project, null, $type, $parentId);

            $assigneeId = isset($data['assignee_id']) && $data['assignee_id'] !== null && $data['assignee_id'] !== ''
                ? (int) $data['assignee_id']
                : null;

            if ($assigneeId !== null) {
                if (! $this->canAssignInProject($actor, $project)) {
                    throw ValidationException::withMessages([
                        'assignee_id' => 'Only Admin, the managing Project Manager, or the assigned Product Owner can assign work items.',
                    ]);
                }

                $this->assertEligibleAssignee($project, $assigneeId);
            }

            $keyData = $this->keyService->generateNextKey($project);

            $workItem = new WorkItem([
                'parent_id' => $parentId,
                'title' => (string) $data['title'],
                'description' => $data['description'] ?? null,
                'acceptance_criteria' => $data['acceptance_criteria'] ?? null,
                'story_points' => (int) ($data['story_points'] ?? 0),
                'estimated_minutes' => array_key_exists('estimated_minutes', $data) && $data['estimated_minutes'] !== null
                    ? (int) $data['estimated_minutes']
                    : null,
                'type' => $type->value,
                'priority' => $data['priority'],
                'assignee_id' => $assigneeId,
                'due_date' => $data['due_date'] ?? null,
            ]);

            $workItem->forceFill([
                'project_id' => $project->id,
                'sprint_id' => null,
                'item_number' => $keyData['item_number'],
                'item_key' => $keyData['item_key'],
                'status' => WorkItemStatus::Todo->value,
                'reporter_id' => $actor->id,
                'status_changed_at' => now(),
            ]);

            $workItem->save();

            return $workItem->load([
                'project:id,key,name,profile,status,manager_id,product_owner_id',
                'parent:id,project_id,item_key,title,type',
                'assignee:id,name,email,role,avatar,is_active',
                'reporter:id,name,email,role,avatar',
            ]);
        });
    }

    /**
     * Update mutable details of an existing work item while preserving workflow fields.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(User $actor, Project $project, WorkItem $workItem, array $data): WorkItem
    {
        abort_if(! $workItem->belongsToProject($project), 404);

        return DB::transaction(function () use ($actor, $project, $workItem, $data): WorkItem {
            $newType = $data['type'] instanceof WorkItemType
                ? $data['type']
                : WorkItemType::from((string) $data['type']);

            if ($workItem->isEpic() && $newType !== WorkItemType::Epic && $workItem->children()->exists()) {
                throw ValidationException::withMessages([
                    'type' => 'Cannot change the type of an Epic while it has active child work items. Detach or reassign those child items first.',
                ]);
            }

            $parentId = array_key_exists('parent_id', $data) && $data['parent_id'] !== null && $data['parent_id'] !== ''
                ? (int) $data['parent_id']
                : null;

            $this->assertValidParent($project, $workItem, $newType, $parentId);

            $assigneeId = $workItem->assignee_id;

            if (array_key_exists('assignee_id', $data)) {
                $requestedAssigneeId = $data['assignee_id'] !== null && $data['assignee_id'] !== ''
                    ? (int) $data['assignee_id']
                    : null;

                if ($requestedAssigneeId !== $workItem->assignee_id) {
                    $workItem->setRelation('project', $project);

                    if (! Gate::forUser($actor)->allows('assign', $workItem)) {
                        throw ValidationException::withMessages([
                            'assignee_id' => 'Only Admin, the managing Project Manager, or the assigned Product Owner can assign or reassign work items.',
                        ]);
                    }

                    if ($requestedAssigneeId !== null) {
                        $this->assertEligibleAssignee($project, $requestedAssigneeId);
                    }

                    $assigneeId = $requestedAssigneeId;
                }
            }

            $workItem->fill([
                'parent_id' => $parentId,
                'title' => (string) $data['title'],
                'description' => $data['description'] ?? null,
                'acceptance_criteria' => $data['acceptance_criteria'] ?? null,
                'story_points' => (int) ($data['story_points'] ?? 0),
                'estimated_minutes' => array_key_exists('estimated_minutes', $data) && $data['estimated_minutes'] !== null
                    ? (int) $data['estimated_minutes']
                    : null,
                'type' => $newType->value,
                'priority' => $data['priority'],
                'assignee_id' => $assigneeId,
                'due_date' => $data['due_date'] ?? null,
            ]);

            $workItem->save();

            return $workItem->load([
                'project:id,key,name,profile,status,manager_id,product_owner_id',
                'parent:id,project_id,item_key,title,type',
                'assignee:id,name,email,role,avatar,is_active',
                'reporter:id,name,email,role,avatar',
            ]);
        });
    }

    /**
     * Assign or unassign a work item to an eligible active member of the project.
     *
     * @throws ValidationException
     */
    public function assign(Project $project, WorkItem $workItem, ?int $assigneeId): WorkItem
    {
        abort_if(! $workItem->belongsToProject($project), 404);

        return DB::transaction(function () use ($project, $workItem, $assigneeId): WorkItem {
            if ($assigneeId !== null) {
                $this->assertEligibleAssignee($project, $assigneeId);
            }

            $workItem->assignee_id = $assigneeId;
            $workItem->save();

            return $workItem->load([
                'assignee:id,name,email,role,avatar,is_active',
            ]);
        });
    }

    /**
     * Link or unlink a work item's parent Epic within the same project.
     *
     * @throws ValidationException
     */
    public function assignParent(Project $project, WorkItem $workItem, ?int $parentId): WorkItem
    {
        abort_if(! $workItem->belongsToProject($project), 404);

        return DB::transaction(function () use ($project, $workItem, $parentId): WorkItem {
            $this->assertValidParent($project, $workItem, $workItem->type, $parentId);

            $workItem->parent_id = $parentId;
            $workItem->save();

            return $workItem->load([
                'parent:id,project_id,item_key,title,type,status',
            ]);
        });
    }

    /**
     * Mark a work item as blocked, or update its blocking details while preserving
     * the original blocked_at timestamp.
     *
     * @return array{work_item: WorkItem, was_already_blocked: bool, blocked_count: int}
     *
     * @throws ValidationException
     */
    public function block(Project $project, WorkItem $workItem, string $reason, int $ownerId): array
    {
        abort_if(! $workItem->belongsToProject($project), 404);

        return DB::transaction(function () use ($project, $workItem, $reason, $ownerId): array {
            $lockedItem = WorkItem::query()
                ->forProject($project)
                ->whereKey($workItem->id)
                ->lockForUpdate()
                ->first();

            if ($lockedItem === null) {
                abort(404);
            }

            $trimmedReason = trim($reason);
            if ($trimmedReason === '') {
                throw ValidationException::withMessages([
                    'blocked_reason' => 'Please provide a reason for blocking this work item.',
                ]);
            }

            if (mb_strlen($trimmedReason) > 1000) {
                throw ValidationException::withMessages([
                    'blocked_reason' => 'The blocking reason must not exceed 1000 characters.',
                ]);
            }

            $wasAlreadyBlocked = $lockedItem->isBlocked();

            if (! $wasAlreadyBlocked && $lockedItem->isDone()) {
                throw ValidationException::withMessages([
                    'blocked_reason' => 'Completed work items cannot be blocked. Reopen the item first.',
                ]);
            }

            if (! $this->isEligibleAssignee($project, $ownerId)) {
                throw ValidationException::withMessages([
                    'blocked_owner_id' => 'The selected responsible owner must be an active member of this project.',
                ]);
            }

            $blockedAt = $wasAlreadyBlocked && $lockedItem->blocked_at !== null
                ? $lockedItem->blocked_at
                : now();

            $lockedItem->forceFill([
                'is_blocked' => true,
                'blocked_reason' => $trimmedReason,
                'blocked_owner_id' => $ownerId,
                'blocked_at' => $blockedAt,
            ])->save();

            $lockedItem->setRelation('project', $project);
            $lockedItem->load([
                'parent:id,project_id,item_key,title,type,status',
                'assignee:id,name,email,role,avatar,is_active',
                'reporter:id,name,email,role,avatar',
                'blockedOwner:id,name,email,role,avatar,is_active',
            ]);

            $blockedCount = WorkItem::query()
                ->forProject($project)
                ->blocked()
                ->count();

            return [
                'work_item' => $lockedItem,
                'was_already_blocked' => $wasAlreadyBlocked,
                'blocked_count' => $blockedCount,
            ];
        });
    }

    /**
     * Clear blocking state and metadata for a work item without altering status,
     * lifecycle timestamps, card age, history, or ordering.
     *
     * @return array{work_item: WorkItem, was_blocked: bool, blocked_count: int}
     */
    public function unblock(Project $project, WorkItem $workItem): array
    {
        abort_if(! $workItem->belongsToProject($project), 404);

        return DB::transaction(static function () use ($project, $workItem): array {
            $lockedItem = WorkItem::query()
                ->forProject($project)
                ->whereKey($workItem->id)
                ->lockForUpdate()
                ->first();

            if ($lockedItem === null) {
                abort(404);
            }

            $wasBlocked = $lockedItem->isBlocked();

            $lockedItem->forceFill([
                'is_blocked' => false,
                'blocked_reason' => null,
                'blocked_owner_id' => null,
                'blocked_at' => null,
            ])->save();

            $lockedItem->setRelation('project', $project);
            $lockedItem->load([
                'parent:id,project_id,item_key,title,type,status',
                'assignee:id,name,email,role,avatar,is_active',
                'reporter:id,name,email,role,avatar',
                'blockedOwner:id,name,email,role,avatar,is_active',
            ]);

            $blockedCount = WorkItem::query()
                ->forProject($project)
                ->blocked()
                ->count();

            return [
                'work_item' => $lockedItem,
                'was_blocked' => $wasBlocked,
                'blocked_count' => $blockedCount,
            ];
        });
    }

    /**
     * Soft-delete a work item. Epics with active non-deleted children cannot be deleted.
     *
     * @throws ValidationException
     */
    public function delete(Project $project, WorkItem $workItem): string
    {
        abort_if(! $workItem->belongsToProject($project), 404);

        return DB::transaction(static function () use ($workItem): string {
            if ($workItem->isEpic()) {
                $childCount = $workItem->children()->count();

                if ($childCount > 0) {
                    $label = $childCount === 1
                        ? '1 active child work item'
                        : "{$childCount} active child work items";

                    throw ValidationException::withMessages([
                        'work_item' => "Cannot delete Epic {$workItem->item_key} while it has {$label}. Detach or reassign those items first.",
                    ]);
                }
            }

            $itemKey = $workItem->item_key;
            $workItem->delete();

            return $itemKey;
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertValidParent(Project $project, ?WorkItem $workItem, WorkItemType $type, ?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        if ($type === WorkItemType::Epic) {
            throw ValidationException::withMessages([
                'parent_id' => 'Epics cannot be assigned to a parent Epic.',
            ]);
        }

        if ($workItem !== null && $this->wouldCreateCycle($project, $workItem, $parentId)) {
            throw ValidationException::withMessages([
                'parent_id' => 'This parent relationship would create a circular hierarchy.',
            ]);
        }

        $parent = WorkItem::query()
            ->whereKey($parentId)
            ->select(['id', 'project_id', 'type'])
            ->first();

        if ($parent === null || $parent->project_id !== $project->id) {
            throw ValidationException::withMessages([
                'parent_id' => 'The selected parent Epic must belong to this project and must not be deleted.',
            ]);
        }

        if (! $parent->isEpic()) {
            throw ValidationException::withMessages([
                'parent_id' => 'The selected parent work item must be an Epic.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertEligibleAssignee(Project $project, int $assigneeId): void
    {
        if (! $this->isEligibleAssignee($project, $assigneeId)) {
            throw ValidationException::withMessages([
                'assignee_id' => 'The selected assignee must be an active member of this project.',
            ]);
        }
    }
}
