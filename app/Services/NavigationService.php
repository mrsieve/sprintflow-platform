<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

class NavigationService
{
    /**
     * Build the permission-aware sidebar navigation structure.
     *
     * @param  Collection<int, Project>  $accessibleProjects
     * @return list<array{
     *     label: string,
     *     items: list<array{
     *         key: string,
     *         label: string,
     *         icon: string,
     *         route: string,
     *         url: string|null,
     *         active: bool,
     *         enabled: bool
     *     }>
     * }>
     */
    public function forUser(User $user, ?Project $currentProject, Collection $accessibleProjects): array
    {
        $query = $this->projectSelectorQuery($currentProject);
        $showSprints = $this->shouldShowSprints($user, $currentProject, $accessibleProjects);

        $groups = [
            [
                'label' => 'WORKSPACE',
                'items' => [
                    $this->makeItem('dashboard', 'Dashboard', 'layout-dashboard', 'dashboard', ['dashboard'], $query),
                    $this->makeItem('projects', 'Projects', 'folder-kanban', 'projects.index', ['projects.*'], $query),
                ],
            ],
            [
                'label' => 'PROJECT MANAGEMENT',
                'items' => array_values(array_filter([
                    $this->makeItem('backlog', 'Backlog', 'list-todo', 'backlog.index', ['backlog.*'], $query),
                    $this->makeItem('board', 'Board', 'kanban', 'board.index', ['board.*'], $query),
                    $showSprints
                        ? $this->makeItem('sprints', 'Sprints', 'calendar-range', 'sprints.index', ['sprints.*'], $query)
                        : null,
                    $this->makeItem('bugs', 'Bug Reports', 'bug', 'bugs.index', ['bugs.*'], $query),
                ])),
            ],
            [
                'label' => 'MONITORING',
                'items' => array_values(array_filter([
                    Gate::forUser($user)->allows('view-attention-feed')
                        ? $this->makeItem('attention', 'Attention Feed', 'alert-triangle', 'attention.index', ['attention.*'], $query)
                        : null,
                    Gate::forUser($user)->allows('view-time-tracking')
                        ? $this->makeItem('time-tracking', 'Time Tracking', 'clock', 'time-tracking.index', ['time-tracking.*'], $query)
                        : null,
                ])),
            ],
            [
                'label' => 'ADMINISTRATION',
                'items' => array_values(array_filter([
                    Gate::forUser($user)->allows('view-members')
                        ? $this->makeItem('members', 'Members', 'users', 'members.index', ['members.*'], $query)
                        : null,
                    $this->makeItem('settings', 'Settings', 'settings', 'settings.index', ['settings.*']),
                ])),
            ],
        ];

        return array_values(array_filter(
            $groups,
            static fn (array $group): bool => count($group['items']) > 0
        ));
    }

    /**
     * Determine whether the Sprints navigation item should be visible.
     * Lite projects hide sprint functionality for all roles.
     *
     * @param  Collection<int, Project>  $accessibleProjects
     */
    public function shouldShowSprints(User $user, ?Project $currentProject, Collection $accessibleProjects): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($currentProject !== null) {
            return $currentProject->supportsSprints();
        }

        if ($accessibleProjects->isNotEmpty() && $accessibleProjects->every(fn (Project $project): bool => ! $project->supportsSprints())) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    public function projectSelectorQuery(?Project $project): array
    {
        if ($project === null) {
            return [];
        }

        return ['project' => $project->key];
    }

    /**
     * @param  list<string>  $activePatterns
     * @param  array<string, string>  $parameters
     * @return array{
     *     key: string,
     *     label: string,
     *     icon: string,
     *     route: string,
     *     url: string|null,
     *     active: bool,
     *     enabled: bool
     * }
     */
    private function makeItem(
        string $key,
        string $label,
        string $icon,
        string $routeName,
        array $activePatterns,
        array $parameters = []
    ): array {
        $enabled = Route::has($routeName);

        return [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'route' => $routeName,
            'url' => $enabled ? route($routeName, $parameters) : null,
            'active' => $enabled && request()->routeIs(...$activePatterns),
            'enabled' => $enabled,
        ];
    }
}
