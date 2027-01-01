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
use Illuminate\Validation\ValidationException;

class ProjectService
{
    public function __construct(
        private readonly ProjectProfileService $profileService,
        private readonly BoardService $boardService
    ) {}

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
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filters['search']));
            $pattern = "%{$escaped}%";

            $query->where(function (Builder $searchQuery) use ($pattern): void {
                $searchQuery->whereRaw("LOWER(`key`) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(objective) LIKE ? ESCAPE '!'", [$pattern]);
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
     * Create a new Draft project with a server-computed profile recommendation
     * and optional authorized override.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $creator, array $data): Project
    {
        return DB::transaction(function () use ($creator, $data): Project {
            $managerId = $creator->isAdmin()
                ? (int) $data['manager_id']
                : $creator->id;

            $evaluation = $this->profileService->evaluateFromInput($data);
            $requestedProfile = $this->extractRequestedProfile($data, $evaluation['profile']);
            $resolvedProfile = $this->profileService->resolveProfileSelection(
                $evaluation['profile'],
                $requestedProfile,
                isset($data['profile_override_reason']) && is_string($data['profile_override_reason'])
                    ? $data['profile_override_reason']
                    : null
            );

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
                'suggested_profile' => $resolvedProfile['suggested_profile']->value,
                'profile' => $resolvedProfile['profile']->value,
                'profile_override_reason' => $resolvedProfile['profile_override_reason'],
            ]);

            $project->created_by = $creator->id;
            $project->status = ProjectStatus::Draft;
            $project->activated_at = null;
            $project->next_item_number = 1;
            $project->save();

            $this->boardService->ensureDefaultColumns($project);

            return $project;
        });
    }

    /**
     * Update editable project fields, recompute the suggested profile server-side,
     * and apply authorized profile acceptance or overrides while preserving status.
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

            $evaluation = $this->profileService->evaluateFromInput($data);
            $requestedProfile = $this->extractRequestedProfile($data, $evaluation['profile']);
            $resolvedProfile = $this->profileService->resolveProfileSelection(
                $evaluation['profile'],
                $requestedProfile,
                isset($data['profile_override_reason']) && is_string($data['profile_override_reason'])
                    ? $data['profile_override_reason']
                    : null,
                $project->profile,
                $project->profile_override_reason
            );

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
                'suggested_profile' => $resolvedProfile['suggested_profile']->value,
                'profile' => $resolvedProfile['profile']->value,
                'profile_override_reason' => $resolvedProfile['profile_override_reason'],
            ]);

            $project->save();

            return $project->refresh();
        });
    }

    /**
     * Extract an explicit profile choice from validated data without forcing overrides
     * when the request omits profile selection fields.
     *
     * @param  array<string, mixed>  $data
     */
    private function extractRequestedProfile(array $data, ProjectProfile $suggestedProfile): ?ProjectProfile
    {
        if (array_key_exists('override_profile', $data) && $data['override_profile'] === false) {
            return $suggestedProfile;
        }

        if (isset($data['profile']) && is_string($data['profile']) && $data['profile'] !== '') {
            return ProjectProfile::from($data['profile']);
        }

        return null;
    }

    /**
     * Evaluate whether a Draft project meets all requirements for activation.
     *
     * Explicit project_members rows are not required to activate a project
     * because the project already references an assigned manager_id.
     *
     * @return array{
     *     checks: list<array{key: string, label: string, passed: bool, message: string}>,
     *     missing_reasons: list<string>,
     *     can_activate: bool,
     *     assigned_members_count: int
     * }
     */
    public function activationChecklist(Project $project): array
    {
        $project->loadMissing('manager:id,name,is_active');

        $assignedMembersCount = isset($project->memberships_count)
            ? (int) $project->memberships_count
            : $project->memberships()->count();

        $isDraft = $project->isDraft();
        $hasRequiredDetails = trim((string) $project->key) !== ''
            && trim((string) $project->name) !== ''
            && trim((string) $project->objective) !== '';
        $hasValidSizing = $project->team_size >= 1 && $project->duration_weeks >= 1;
        $hasValidDates = $project->end_date === null
            || ($project->start_date !== null && $project->end_date->greaterThanOrEqualTo($project->start_date));
        $hasActiveManager = $project->manager !== null && $project->manager->is_active;

        $hasValidEnums = $project->criticality instanceof ProjectCriticality
            && $project->suggested_profile instanceof ProjectProfile
            && $project->profile instanceof ProjectProfile;
        $evaluatedProfile = $hasValidEnums
            ? $this->profileService->evaluateProject($project)['profile']
            : null;
        $hasSuggestionDrift = $hasValidEnums && $project->suggested_profile !== $evaluatedProfile;
        $isOverridden = $hasValidEnums && $project->profile !== $evaluatedProfile;
        $hasValidOverrideReason = ! $isOverridden
            || trim((string) $project->profile_override_reason) !== '';
        $hasValidProfile = $hasValidEnums && ! $hasSuggestionDrift && $hasValidOverrideReason;

        if (! $hasValidEnums) {
            $profileMessage = 'Project criticality, suggested profile, and selected profile must be valid.';
        } elseif ($hasSuggestionDrift) {
            $profileMessage = "Recommended profile is {$evaluatedProfile->label()} based on current project attributes, but saved suggestion is {$project->suggested_profile->label()}. Review and save the project profile before activation.";
        } elseif (! $hasValidOverrideReason) {
            $profileMessage = "An override reason is required when the selected {$project->profile->label()} profile differs from the recommended {$evaluatedProfile->label()} profile.";
        } elseif ($isOverridden) {
            $profileMessage = "{$project->profile->label()} profile (override reason recorded; recommended: {$evaluatedProfile->label()}).";
        } else {
            $profileMessage = "{$project->profile->label()} profile (matches recommendation).";
        }

        $checks = [
            [
                'key' => 'is_draft',
                'label' => 'Project status is Draft',
                'passed' => $isDraft,
                'message' => $isDraft
                    ? 'Ready to transition from Draft to Active.'
                    : 'Only Draft projects can be activated.',
            ],
            [
                'key' => 'has_required_details',
                'label' => 'Required project details provided',
                'passed' => $hasRequiredDetails,
                'message' => $hasRequiredDetails
                    ? 'Key, name, and objective are set.'
                    : 'Project key, name, and objective are required before activation.',
            ],
            [
                'key' => 'has_valid_sizing',
                'label' => 'Valid team size and duration',
                'passed' => $hasValidSizing,
                'message' => $hasValidSizing
                    ? "Team size {$project->team_size} and duration {$project->duration_weeks} ".($project->duration_weeks === 1 ? 'week.' : 'weeks.')
                    : 'Team size and duration in weeks must both be greater than zero.',
            ],
            [
                'key' => 'has_valid_dates',
                'label' => 'Consistent project schedule dates',
                'passed' => $hasValidDates,
                'message' => $hasValidDates
                    ? ($project->start_date && $project->end_date
                        ? "Planned from {$project->start_date->format('Y-m-d')} to {$project->end_date->format('Y-m-d')}."
                        : ($project->start_date ? "Starts {$project->start_date->format('Y-m-d')}." : 'No schedule dates required.'))
                    : 'A start date is required and must be on or before the end date.',
            ],
            [
                'key' => 'has_active_manager',
                'label' => 'Active Project Manager assigned',
                'passed' => $hasActiveManager,
                'message' => $hasActiveManager
                    ? "Managed by {$project->manager->name}."
                    : 'An active Project Manager must be assigned before activation.',
            ],
            [
                'key' => 'has_valid_profile',
                'label' => 'Valid project profile configuration',
                'passed' => $hasValidProfile,
                'message' => $profileMessage,
            ],
        ];

        $missingReasons = array_values(array_map(
            static fn (array $check): string => $check['message'],
            array_filter($checks, static fn (array $check): bool => ! $check['passed'])
        ));

        return [
            'checks' => $checks,
            'missing_reasons' => $missingReasons,
            'can_activate' => count($missingReasons) === 0,
            'assigned_members_count' => $assignedMembersCount,
        ];
    }

    /**
     * Activate a Draft project after locking and validating required fields.
     *
     * @throws ValidationException
     */
    public function activate(User $actor, Project $project): Project
    {
        return DB::transaction(function () use ($project): Project {
            /** @var Project $lockedProject */
            $lockedProject = Project::query()
                ->whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProject->load(['manager:id,name,is_active'])->loadCount('memberships');

            $checklist = $this->activationChecklist($lockedProject);

            if (! $lockedProject->isDraft()) {
                throw ValidationException::withMessages([
                    'activation' => 'Only Draft projects can be activated.',
                ]);
            }

            if (! $checklist['can_activate']) {
                throw ValidationException::withMessages([
                    'activation' => implode(' ', $checklist['missing_reasons']),
                ]);
            }

            $lockedProject->status = ProjectStatus::Active;
            $lockedProject->activated_at = now();
            $lockedProject->save();

            return $lockedProject->refresh();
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
