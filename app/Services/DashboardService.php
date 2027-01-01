<?php

namespace App\Services;

use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DashboardService
{
    /**
     * Build database-driven dashboard data scoped to the user's authorized projects.
     *
     * @return array{
     *     accessibleProjects: Collection<int, Project>,
     *     currentProject: Project|null,
     *     stats: array{
     *         total_projects: int,
     *         active_projects: int,
     *         draft_projects: int,
     *         assigned_members: int
     *     },
     *     profileBreakdown: list<array{
     *         profile: ProjectProfile,
     *         label: string,
     *         count: int,
     *         percentage: int,
     *         bar_class: string
     *     }>,
     *     recentProjects: Collection<int, Project>
     * }
     */
    public function buildForUser(User $user, ?string $selectedProjectKey = null): array
    {
        $accessibleProjects = Project::query()
            ->accessibleBy($user)
            ->select(['id', 'key', 'name', 'profile', 'status'])
            ->orderBy('name')
            ->get();

        $currentProject = $this->resolveCurrentProject($accessibleProjects, $selectedProjectKey);

        $scopedQuery = Project::query()->accessibleBy($user);

        if ($currentProject !== null) {
            $scopedQuery->whereKey($currentProject->id);
        }

        $scopedProjectIds = $currentProject !== null
            ? collect([$currentProject->id])
            : $accessibleProjects->pluck('id');

        $totalProjects = $scopedProjectIds->count();
        $activeProjects = (clone $scopedQuery)->where('status', ProjectStatus::Active->value)->count();
        $draftProjects = (clone $scopedQuery)->where('status', ProjectStatus::Draft->value)->count();

        $assignedMembers = $totalProjects > 0
            ? ProjectMember::query()
                ->whereIn('project_id', $scopedProjectIds)
                ->distinct('user_id')
                ->count('user_id')
            : 0;

        $profileCounts = $this->profileCounts($scopedQuery);
        $profileBreakdown = $this->formatProfileBreakdown($profileCounts, $totalProjects);

        $recentProjects = (clone $scopedQuery)
            ->with([
                'manager:id,name',
                'productOwner:id,name',
            ])
            ->withCount('memberships')
            ->latest('updated_at')
            ->limit(5)
            ->get();

        return [
            'accessibleProjects' => $accessibleProjects,
            'currentProject' => $currentProject,
            'stats' => [
                'total_projects' => $totalProjects,
                'active_projects' => $activeProjects,
                'draft_projects' => $draftProjects,
                'assigned_members' => $assignedMembers,
            ],
            'profileBreakdown' => $profileBreakdown,
            'recentProjects' => $recentProjects,
        ];
    }

    /**
     * Resolve the selected project strictly from the user's accessible projects
     * so unauthorized and nonexistent keys return the same null result.
     *
     * @param  Collection<int, Project>  $accessibleProjects
     */
    private function resolveCurrentProject(Collection $accessibleProjects, ?string $selectedProjectKey): ?Project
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
     * @param  Builder<Project>  $scopedQuery
     * @return array<string, int>
     */
    private function profileCounts(Builder $scopedQuery): array
    {
        return (clone $scopedQuery)
            ->selectRaw('profile, COUNT(*) as aggregate')
            ->groupBy('profile')
            ->pluck('aggregate', 'profile')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * @param  array<string, int>  $profileCounts
     * @return list<array{
     *     profile: ProjectProfile,
     *     label: string,
     *     count: int,
     *     percentage: int,
     *     bar_class: string
     * }>
     */
    private function formatProfileBreakdown(array $profileCounts, int $totalProjects): array
    {
        $colors = [
            ProjectProfile::Formal->value => 'bg-accent',
            ProjectProfile::Standard->value => 'bg-primary',
            ProjectProfile::Lite->value => 'bg-success',
        ];

        return array_map(
            static function (ProjectProfile $profile) use ($profileCounts, $totalProjects, $colors): array {
                $count = $profileCounts[$profile->value] ?? 0;
                $percentage = $totalProjects > 0 ? (int) round(($count / $totalProjects) * 100) : 0;

                return [
                    'profile' => $profile,
                    'label' => $profile->label(),
                    'count' => $count,
                    'percentage' => $percentage,
                    'bar_class' => $colors[$profile->value],
                ];
            },
            ProjectProfile::cases()
        );
    }
}
