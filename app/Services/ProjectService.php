<?php

namespace App\Services;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectService
{
    /**
     * Load lightweight accessible project options for layout selectors and navigation.
     *
     * @return Collection<int, Project>
     */
    public function accessibleOptionsForUser(User $user): Collection
    {
        return Project::query()
            ->accessibleBy($user)
            ->select(['id', 'key', 'name', 'profile', 'status'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Resolve the selected project strictly from the user's accessible projects
     * so unauthorized and nonexistent keys return the same null result.
     *
     * @param  Collection<int, Project>  $accessibleProjects
     */
    public function resolveCurrentProject(Collection $accessibleProjects, ?string $selectedProjectKey): ?Project
    {
        if ($selectedProjectKey === null) {
            return null;
        }

        $normalizedKey = strtoupper(trim($selectedProjectKey));

        if ($normalizedKey === '') {
            return null;
        }

        return $accessibleProjects->first(
            static fn (Project $project): bool => strtoupper($project->key) === $normalizedKey
        );
    }

    /**
     * Normalize and validate query filters for the project listing page.
     *
     * @param  array<string, mixed>  $rawFilters
     * @return array{
     *     search: string,
     *     status: string,
     *     profile: string,
     *     criticality: string,
     *     sort: string
     * }
     */
    public function normalizeFilters(array $rawFilters): array
    {
        $search = is_string($rawFilters['search'] ?? null)
            ? mb_substr(trim($rawFilters['search']), 0, 100)
            : '';

        $status = is_string($rawFilters['status'] ?? null) && in_array($rawFilters['status'], ProjectStatus::values(), true)
            ? $rawFilters['status']
            : '';

        $profile = is_string($rawFilters['profile'] ?? null) && in_array($rawFilters['profile'], ProjectProfile::values(), true)
            ? $rawFilters['profile']
            : '';

        $criticality = is_string($rawFilters['criticality'] ?? null) && in_array($rawFilters['criticality'], ProjectCriticality::values(), true)
            ? $rawFilters['criticality']
            : '';

        $allowedSorts = ['updated_desc', 'name_asc', 'key_asc', 'duration_desc'];
        $sort = is_string($rawFilters['sort'] ?? null) && in_array($rawFilters['sort'], $allowedSorts, true)
            ? $rawFilters['sort']
            : 'updated_desc';

        return [
            'search' => $search,
            'status' => $status,
            'profile' => $profile,
            'criticality' => $criticality,
            'sort' => $sort,
        ];
    }

    /**
     * Return a paginated, authorized list of projects matching the given filters.
     *
     * @param  array{
     *     search: string,
     *     status: string,
     *     profile: string,
     *     criticality: string,
     *     sort: string
     * }  $filters
     * @return LengthAwarePaginator<int, Project>
     */
    public function listForUser(User $user, array $filters): LengthAwarePaginator
    {
        $query = Project::query()
            ->accessibleBy($user)
            ->with([
                'manager:id,name',
                'productOwner:id,name',
                'creator:id,name',
            ])
            ->withCount('memberships');

        if ($filters['search'] !== '') {
            $escaped = addcslashes(mb_strtolower($filters['search']), '%_\\');
            $pattern = "%{$escaped}%";

            $query->where(function (Builder $searchQuery) use ($pattern): void {
                $searchQuery->whereRaw('LOWER(`key`) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(objective) LIKE ?', [$pattern]);
            });
        }

        if ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['profile'] !== '') {
            $query->where('profile', $filters['profile']);
        }

        if ($filters['criticality'] !== '') {
            $query->where('criticality', $filters['criticality']);
        }

        match ($filters['sort']) {
            'name_asc' => $query->orderBy('name')->orderBy('id'),
            'key_asc' => $query->orderBy('key')->orderBy('id'),
            'duration_desc' => $query->orderByDesc('duration_weeks')->orderBy('name'),
            default => $query->latest('updated_at')->orderByDesc('id'),
        };

        return $query->paginate(12)->withQueryString();
    }

    /**
     * Create a new Draft project with Standard profile defaults.
     * Automated profile recommendations are deferred to SF-108.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $creator, array $data): Project
    {
        return DB::transaction(function () use ($creator, $data): Project {
            $managerId = $creator->isAdmin()
                ? (int) $data['manager_id']
                : $creator->id;

            $project = new Project([
                'key' => $data['key'],
                'name' => $data['name'],
                'objective' => $data['objective'],
                'description' => $data['description'] ?? null,
                'manager_id' => $managerId,
                'product_owner_id' => isset($data['product_owner_id']) ? (int) $data['product_owner_id'] : null,
                'team_size' => (int) $data['team_size'],
                'duration_weeks' => (int) $data['duration_weeks'],
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'has_external_customer' => (bool) ($data['has_external_customer'] ?? false),
                'requires_contract' => (bool) ($data['requires_contract'] ?? false),
                'criticality' => $data['criticality'],
                'suggested_profile' => ProjectProfile::Standard->value,
                'profile' => ProjectProfile::Standard->value,
                'profile_override_reason' => null,
            ]);

            $project->created_by = $creator->id;
            $project->status = ProjectStatus::Draft;
            $project->activated_at = null;
            $project->next_item_number = 1;
            $project->save();

            return $project;
        });
    }

    /**
     * Update editable project fields while preserving profile and status state.
     * Only Admins may reassign manager_id.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Project $project, array $data): Project
    {
        return DB::transaction(function () use ($actor, $project, $data): Project {
            $managerId = $actor->isAdmin()
                ? (int) $data['manager_id']
                : $project->manager_id;

            $project->fill([
                'key' => $data['key'],
                'name' => $data['name'],
                'objective' => $data['objective'],
                'description' => $data['description'] ?? null,
                'manager_id' => $managerId,
                'product_owner_id' => isset($data['product_owner_id']) ? (int) $data['product_owner_id'] : null,
                'team_size' => (int) $data['team_size'],
                'duration_weeks' => (int) $data['duration_weeks'],
                'start_date' => $data['start_date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'has_external_customer' => (bool) ($data['has_external_customer'] ?? false),
                'requires_contract' => (bool) ($data['requires_contract'] ?? false),
                'criticality' => $data['criticality'],
            ]);

            $project->save();

            return $project->refresh();
        });
    }

    /**
     * Permanently delete a project and cascade its memberships.
     */
    public function delete(Project $project): void
    {
        DB::transaction(static function () use ($project): void {
            $project->delete();
        });
    }

    /**
     * Active Project Managers eligible for assignment by an Admin.
     *
     * @return Collection<int, User>
     */
    public function assignableManagers(): Collection
    {
        return User::query()
            ->active()
            ->withRole(UserRole::ProjectManager)
            ->select(['id', 'name', 'email', 'role'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Active Product Owners eligible for optional assignment.
     *
     * @return Collection<int, User>
     */
    public function assignableProductOwners(): Collection
    {
        return User::query()
            ->active()
            ->withRole(UserRole::ProductOwner)
            ->select(['id', 'name', 'email', 'role'])
            ->orderBy('name')
            ->get();
    }
}
