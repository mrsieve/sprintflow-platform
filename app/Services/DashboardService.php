<?php

namespace App\Services;

use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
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
     *     workItemStats: array{
     *         total_items: int,
     *         todo_items: int,
     *         in_progress_items: int,
     *         review_items: int,
     *         done_items: int,
     *         blocked_items: int,
     *         open_bugs: int,
     *         completion_percentage: int
     *     },
     *     statusBreakdown: list<array{
     *         status: WorkItemStatus,
     *         label: string,
     *         count: int,
     *         percentage: int,
     *         bar_class: string
     *     }>,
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

        $workItemStats = $this->workItemStats($scopedProjectIds);
        $statusBreakdown = $this->formatStatusBreakdown($workItemStats);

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
            'workItemStats' => $workItemStats,
            'statusBreakdown' => $statusBreakdown,
            'profileBreakdown' => $profileBreakdown,
            'recentProjects' => $recentProjects,
        ];
    }

    /**
     * Compute aggregate Task 2 work item statistics across the scoped projects
     * using a single read-only query.
     *
     * @param  Collection<int, int>  $scopedProjectIds
     * @return array{
     *     total_items: int,
     *     todo_items: int,
     *     in_progress_items: int,
     *     review_items: int,
     *     done_items: int,
     *     blocked_items: int,
     *     open_bugs: int,
     *     completion_percentage: int
     * }
     */
    private function workItemStats(Collection $scopedProjectIds): array
    {
        if ($scopedProjectIds->isEmpty()) {
            return [
                'total_items' => 0,
                'todo_items' => 0,
                'in_progress_items' => 0,
                'review_items' => 0,
                'done_items' => 0,
                'blocked_items' => 0,
                'open_bugs' => 0,
                'completion_percentage' => 0,
            ];
        }

        $row = WorkItem::query()
            ->whereIn('project_id', $scopedProjectIds)
            ->selectRaw('COUNT(*) as total_items')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as todo_items', [WorkItemStatus::Todo->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress_items', [WorkItemStatus::InProgress->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as review_items', [WorkItemStatus::Review->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as done_items', [WorkItemStatus::Done->value])
            ->selectRaw('SUM(CASE WHEN is_blocked = 1 THEN 1 ELSE 0 END) as blocked_items')
            ->selectRaw('SUM(CASE WHEN type = ? AND status != ? THEN 1 ELSE 0 END) as open_bugs', [
                WorkItemType::Bug->value,
                WorkItemStatus::Done->value,
            ])
            ->first();

        $totalItems = (int) ($row?->total_items ?? 0);
        $doneItems = (int) ($row?->done_items ?? 0);

        return [
            'total_items' => $totalItems,
            'todo_items' => (int) ($row?->todo_items ?? 0),
            'in_progress_items' => (int) ($row?->in_progress_items ?? 0),
            'review_items' => (int) ($row?->review_items ?? 0),
            'done_items' => $doneItems,
            'blocked_items' => (int) ($row?->blocked_items ?? 0),
            'open_bugs' => (int) ($row?->open_bugs ?? 0),
            'completion_percentage' => $totalItems > 0 ? (int) round(($doneItems / $totalItems) * 100) : 0,
        ];
    }

    /**
     * @param  array{
     *     total_items: int,
     *     todo_items: int,
     *     in_progress_items: int,
     *     review_items: int,
     *     done_items: int,
     *     blocked_items: int,
     *     open_bugs: int,
     *     completion_percentage: int
     * }  $workItemStats
     * @return list<array{
     *     status: WorkItemStatus,
     *     label: string,
     *     count: int,
     *     percentage: int,
     *     bar_class: string
     * }>
     */
    private function formatStatusBreakdown(array $workItemStats): array
    {
        $totalItems = $workItemStats['total_items'];

        $countsByStatus = [
            WorkItemStatus::Todo->value => $workItemStats['todo_items'],
            WorkItemStatus::InProgress->value => $workItemStats['in_progress_items'],
            WorkItemStatus::Review->value => $workItemStats['review_items'],
            WorkItemStatus::Done->value => $workItemStats['done_items'],
        ];

        $colors = [
            WorkItemStatus::Todo->value => 'bg-slate-400',
            WorkItemStatus::InProgress->value => 'bg-primary',
            WorkItemStatus::Review->value => 'bg-warning',
            WorkItemStatus::Done->value => 'bg-success',
        ];

        return array_map(
            static function (WorkItemStatus $status) use ($countsByStatus, $totalItems, $colors): array {
                $count = $countsByStatus[$status->value] ?? 0;
                $percentage = $totalItems > 0 ? (int) round(($count / $totalItems) * 100) : 0;

                return [
                    'status' => $status,
                    'label' => $status->label(),
                    'count' => $count,
                    'percentage' => $percentage,
                    'bar_class' => $colors[$status->value],
                ];
            },
            WorkItemStatus::cases()
        );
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
