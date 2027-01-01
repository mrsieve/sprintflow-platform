<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectMemberService
{
    /**
     * Normalize and validate query filters for the Members page.
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{search: string, role: string}
     */
    public function normalizeFilters(array $rawFilters): array
    {
        $search = is_string($rawFilters['search'] ?? null)
            ? mb_substr(trim($rawFilters['search']), 0, 100)
            : '';

        $role = is_string($rawFilters['role'] ?? null) && in_array($rawFilters['role'], UserRole::values(), true)
            ? $rawFilters['role']
            : '';

        return [
            'search' => $search,
            'role' => $role,
        ];
    }

    /**
     * Return a paginated, authorized list of project memberships matching the given filters.
     *
     * @param  array{search: string, role: string}  $filters
     * @return LengthAwarePaginator<int, ProjectMember>
     */
    public function listMembershipsForUser(User $user, ?Project $currentProject, array $filters): LengthAwarePaginator
    {
        $accessibleProjectIds = $currentProject !== null
            ? collect([$currentProject->id])
            : Project::query()->accessibleBy($user)->pluck('id');

        if ($accessibleProjectIds->isEmpty()) {
            return ProjectMember::query()
                ->whereRaw('1 = 0')
                ->paginate(15)
                ->withQueryString();
        }

        $query = ProjectMember::query()
            ->whereIn('project_id', $accessibleProjectIds)
            ->with([
                'project:id,key,name,profile,status,manager_id,product_owner_id',
                'user:id,name,email,role,avatar,is_active',
                'addedBy:id,name',
            ]);

        if ($filters['role'] !== '') {
            $query->whereHas('user', static function (Builder $userQuery) use ($filters): void {
                $userQuery->where('role', $filters['role']);
            });
        }

        if ($filters['search'] !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filters['search']));
            $pattern = "%{$escaped}%";

            $query->where(function (Builder $searchQuery) use ($pattern, $currentProject): void {
                $searchQuery->whereHas('user', static function (Builder $userQuery) use ($pattern): void {
                    $userQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]);
                });

                if ($currentProject === null) {
                    $searchQuery->orWhereHas('project', static function (Builder $projectQuery) use ($pattern): void {
                        $projectQuery->whereRaw("LOWER(`key`) LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern]);
                    });
                }
            });
        }

        return $query
            ->orderByDesc('joined_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();
    }

    /**
     * Return eager-loaded members for a project detail preview.
     *
     * @return Collection<int, ProjectMember>
     */
    public function membersForProject(Project $project, int $limit = 6): Collection
    {
        return ProjectMember::query()
            ->where('project_id', $project->id)
            ->with([
                'user:id,name,email,role,avatar,is_active',
                'addedBy:id,name',
            ])
            ->orderByDesc('joined_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Return active users who are not already members of the given project.
     * Callers must authorize manageMembers / ProjectMemberPolicy::create first.
     *
     * @return Collection<int, User>
     */
    public function eligibleUsersForProject(Project $project): Collection
    {
        $existingUserIds = ProjectMember::query()
            ->where('project_id', $project->id)
            ->pluck('user_id');

        return User::query()
            ->active()
            ->when(
                $existingUserIds->isNotEmpty(),
                static fn (Builder $query) => $query->whereNotIn('id', $existingUserIds)
            )
            ->select(['id', 'name', 'email', 'role'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Add an active eligible user to the given project.
     *
     * @throws ValidationException
     */
    public function addMember(User $actor, Project $project, int $userId): ProjectMember
    {
        return DB::transaction(function () use ($actor, $project, $userId): ProjectMember {
            $targetUser = User::query()->find($userId);

            if ($targetUser === null || ! $targetUser->is_active) {
                throw ValidationException::withMessages([
                    'user_id' => 'The selected user must be an active account.',
                ]);
            }

            $alreadyMember = ProjectMember::query()
                ->where('project_id', $project->id)
                ->where('user_id', $targetUser->id)
                ->exists();

            if ($alreadyMember) {
                throw ValidationException::withMessages([
                    'user_id' => 'This user is already a member of this project.',
                ]);
            }

            try {
                $membership = new ProjectMember([
                    'project_id' => $project->id,
                    'user_id' => $targetUser->id,
                    'joined_at' => now(),
                ]);
                $membership->added_by = $actor->id;
                $membership->save();
            } catch (QueryException $exception) {
                if ($this->isUniqueConstraintViolation($exception)) {
                    throw ValidationException::withMessages([
                        'user_id' => 'This user is already a member of this project.',
                    ]);
                }

                throw $exception;
            }

            return $membership->load(['user:id,name,email,role,avatar,is_active', 'addedBy:id,name']);
        });
    }

    /**
     * Remove a member from the given project without deleting the user account
     * or altering project ownership (manager_id / product_owner_id / created_by).
     *
     * Blocks removal when the user still has unfinished, non-deleted assigned
     * work items or active blocked ownership within this project. Completed and
     * soft-deleted work items remain preserved for historical attribution.
     *
     * @throws ValidationException
     */
    public function removeMember(Project $project, ProjectMember $membership): string
    {
        abort_if($membership->project_id !== $project->id, 404);

        return DB::transaction(static function () use ($project, $membership): string {
            $memberName = $membership->user?->name ?? 'Member';

            $unfinishedAssignedCount = WorkItem::query()
                ->where('project_id', $project->id)
                ->where('assignee_id', $membership->user_id)
                ->where('status', '!=', WorkItemStatus::Done->value)
                ->count();

            $activeBlockedOwnerCount = WorkItem::query()
                ->where('project_id', $project->id)
                ->where('is_blocked', true)
                ->where('blocked_owner_id', $membership->user_id)
                ->count();

            if ($unfinishedAssignedCount > 0 || $activeBlockedOwnerCount > 0) {
                $reasons = [];

                if ($unfinishedAssignedCount > 0) {
                    $label = $unfinishedAssignedCount === 1
                        ? '1 unfinished assigned work item'
                        : "{$unfinishedAssignedCount} unfinished assigned work items";
                    $reasons[] = $label;
                }

                if ($activeBlockedOwnerCount > 0) {
                    $label = $activeBlockedOwnerCount === 1
                        ? '1 active blocked item as responsible owner'
                        : "{$activeBlockedOwnerCount} active blocked items as responsible owner";
                    $reasons[] = $label;
                }

                $summary = implode(' and ', $reasons);

                throw ValidationException::withMessages([
                    'member' => "Cannot remove {$memberName} from {$project->key} while they still have {$summary} in this project. Reassign those work items first.",
                ]);
            }

            $membership->delete();

            return $memberName;
        });
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? null;
        $driverCode = $exception->errorInfo[1] ?? null;

        return in_array($sqlState, ['23000', '23505'], true)
            || in_array($driverCode, [19, 1062], true);
    }
}
