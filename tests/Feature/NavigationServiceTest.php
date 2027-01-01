<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;
use App\Services\NavigationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NavigationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_navigation_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_navigation_returns_four_groups_and_ten_items_in_design_order(): void
    {
        $user = User::factory()->admin()->create();
        $standardProject = Project::factory()->standard()->create();

        $groups = app(NavigationService::class)->forUser($user, null, collect([$standardProject]));

        $this->assertSame(
            ['WORKSPACE', 'PROJECT MANAGEMENT', 'MONITORING', 'ADMINISTRATION'],
            array_column($groups, 'label')
        );

        $labels = collect($groups)
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('label'))
            ->values()
            ->all();

        $this->assertSame([
            'Dashboard',
            'Projects',
            'Backlog',
            'Board',
            'Sprints',
            'Bug Reports',
            'Attention Feed',
            'Time Tracking',
            'Members',
            'Settings',
        ], $labels);
    }

    public function test_navigation_marks_only_implemented_routes_as_enabled(): void
    {
        $user = User::factory()->projectManager()->create();
        $standardProject = Project::factory()->standard()->create(['manager_id' => $user->id]);

        $groups = app(NavigationService::class)->forUser($user, null, collect([$standardProject]));

        $items = collect($groups)->flatMap(fn (array $group) => $group['items']);

        $dashboard = $items->firstWhere('key', 'dashboard');
        $this->assertTrue($dashboard['enabled']);
        $this->assertSame(route('dashboard'), $dashboard['url']);

        $projects = $items->firstWhere('key', 'projects');
        $this->assertTrue($projects['enabled']);
        $this->assertSame(route('projects.index'), $projects['url']);

        $backlog = $items->firstWhere('key', 'backlog');
        $this->assertTrue($backlog['enabled']);
        $this->assertSame(route('backlog.index'), $backlog['url']);

        $board = $items->firstWhere('key', 'board');
        $this->assertTrue($board['enabled']);
        $this->assertSame(route('board.index'), $board['url']);

        $members = $items->firstWhere('key', 'members');
        $this->assertTrue($members['enabled']);
        $this->assertSame(route('members.index'), $members['url']);

        $unfinished = $items->whereNotIn('key', ['dashboard', 'projects', 'backlog', 'board', 'members']);
        $this->assertCount(5, $unfinished);

        foreach ($unfinished as $item) {
            $this->assertFalse($item['enabled']);
            $this->assertNull($item['url']);
        }
    }

    public function test_all_five_active_roles_see_members_via_existing_gate(): void
    {
        $service = app(NavigationService::class);
        $roles = [
            UserRole::Admin,
            UserRole::ProjectManager,
            UserRole::ProductOwner,
            UserRole::Developer,
            UserRole::QA,
        ];

        foreach ($roles as $role) {
            $user = User::factory()->role($role)->create();
            $project = Project::factory()->standard()->create();

            $groups = $service->forUser($user, null, collect([$project]));
            $keys = collect($groups)
                ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
                ->all();

            $this->assertContains('dashboard', $keys);
            $this->assertContains('members', $keys);
            $this->assertContains('attention', $keys);
            $this->assertContains('time-tracking', $keys);
            $this->assertContains('settings', $keys);
            $this->assertContains('sprints', $keys);
        }
    }

    public function test_inactive_user_hides_gated_items_and_sprints(): void
    {
        $user = User::factory()->inactive()->admin()->create();
        $project = Project::factory()->standard()->create();

        $groups = app(NavigationService::class)->forUser($user, $project, collect([$project]));
        $keys = collect($groups)
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();

        $this->assertNotContains('sprints', $keys);
        $this->assertNotContains('attention', $keys);
        $this->assertNotContains('time-tracking', $keys);
        $this->assertNotContains('members', $keys);
    }

    public function test_sprints_hidden_when_selected_project_is_lite_for_all_roles(): void
    {
        $service = app(NavigationService::class);
        $liteProject = Project::factory()->lite()->create();
        $standardProject = Project::factory()->standard()->create();

        foreach (UserRole::cases() as $role) {
            $user = User::factory()->role($role)->create();
            $groups = $service->forUser($user, $liteProject, collect([$liteProject, $standardProject]));
            $keys = collect($groups)
                ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
                ->all();

            $this->assertNotContains('sprints', $keys);
        }
    }

    public function test_sprints_hidden_when_all_accessible_projects_are_lite(): void
    {
        $user = User::factory()->developer()->create();
        $liteOne = Project::factory()->lite()->create();
        $liteTwo = Project::factory()->lite()->create();

        $groups = app(NavigationService::class)->forUser($user, null, collect([$liteOne, $liteTwo]));
        $keys = collect($groups)
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();

        $this->assertNotContains('sprints', $keys);
    }

    public function test_sprints_shown_when_accessible_projects_include_non_lite_and_no_filter_selected(): void
    {
        $user = User::factory()->developer()->create();
        $lite = Project::factory()->lite()->create();
        $formal = Project::factory()->formal()->create();

        $groups = app(NavigationService::class)->forUser($user, null, collect([$lite, $formal]));
        $keys = collect($groups)
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();

        $this->assertContains('sprints', $keys);
    }
}
