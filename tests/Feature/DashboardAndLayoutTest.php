<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardAndLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_guest_is_redirected_to_login_from_dashboard(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_inactive_user_is_logged_out_and_redirected_from_dashboard(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_all_five_roles_render_layout_navigation_profile_and_logout(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Alex Morgan']);
        $pm = User::factory()->projectManager()->create(['name' => 'Daniel Wilson']);
        $po = User::factory()->productOwner()->create(['name' => 'Sophia Carter']);
        $dev = User::factory()->developer()->create(['name' => 'Ethan Parker']);
        $qa = User::factory()->qa()->create(['name' => 'Olivia Davis']);

        $project = Project::factory()->standard()->active()->create([
            'key' => 'WEB',
            'name' => 'Website Redesign',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);

        foreach ([$dev, $qa] as $member) {
            ProjectMember::factory()->create([
                'project_id' => $project->id,
                'user_id' => $member->id,
                'added_by' => $pm->id,
            ]);
        }

        foreach ([$admin, $pm, $po, $dev, $qa] as $user) {
            $response = $this->actingAs($user)->get(route('dashboard'));

            $response->assertOk();
            $response->assertSee('WORKSPACE');
            $response->assertSee('PROJECT MANAGEMENT');
            $response->assertSee('MONITORING');
            $response->assertSee('ADMINISTRATION');
            $response->assertSee('Dashboard');
            $response->assertSee('Projects');
            $response->assertSee('Backlog');
            $response->assertSee('Board');
            $response->assertSee('Sprints');
            $response->assertSee('Bug Reports');
            $response->assertSee('Attention Feed');
            $response->assertSee('Time Tracking');
            $response->assertSee('Members');
            $response->assertSee('Settings');
            $response->assertSee('aria-disabled="true"', false);
            $response->assertSee('Soon');
            $response->assertSee($user->name);
            $response->assertSee($user->email);
            $response->assertSee($user->role->label());
            $response->assertSee($user->initials());
            $response->assertSee(route('logout'), false);
            $response->assertSee('Website Redesign');
            $response->assertSee('No notifications yet');
            $response->assertDontSee('href="#"', false);
        }
    }

    public function test_dashboard_stats_and_project_list_respect_role_scoping(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $managedActive = Project::factory()->standard()->active()->create([
            'key' => 'WEB',
            'name' => 'Website Redesign',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);

        $otherDraft = Project::factory()->formal()->draft()->create([
            'key' => 'MOB',
            'name' => 'Mobile Banking App',
            'manager_id' => $otherPm->id,
            'product_owner_id' => null,
            'created_by' => $otherPm->id,
        ]);

        $liteActive = Project::factory()->lite()->active()->create([
            'key' => 'PORT',
            'name' => 'Student Portfolio',
            'manager_id' => $pm->id,
            'product_owner_id' => null,
            'created_by' => $pm->id,
        ]);

        ProjectMember::factory()->create(['project_id' => $managedActive->id, 'user_id' => $dev->id, 'added_by' => $pm->id]);
        ProjectMember::factory()->create(['project_id' => $managedActive->id, 'user_id' => $qa->id, 'added_by' => $pm->id]);
        ProjectMember::factory()->create(['project_id' => $liteActive->id, 'user_id' => $dev->id, 'added_by' => $pm->id]);
        ProjectMember::factory()->create(['project_id' => $otherDraft->id, 'user_id' => $otherPm->id, 'added_by' => $otherPm->id]);

        // Admin sees all 3 projects (2 active, 1 draft) and 3 distinct assigned members (dev, qa, otherPm).
        $adminResponse = $this->actingAs($admin)->get(route('dashboard'));
        $adminResponse->assertOk();
        $adminResponse->assertSee('Website Redesign');
        $adminResponse->assertSee('Mobile Banking App');
        $adminResponse->assertSee('Student Portfolio');
        $this->assertSame(3, $adminResponse->viewData('stats')['total_projects']);
        $this->assertSame(2, $adminResponse->viewData('stats')['active_projects']);
        $this->assertSame(1, $adminResponse->viewData('stats')['draft_projects']);
        $this->assertSame(3, $adminResponse->viewData('stats')['assigned_members']);

        // PM sees only WEB and PORT (not MOB).
        $pmResponse = $this->actingAs($pm)->get(route('dashboard'));
        $pmResponse->assertOk();
        $pmResponse->assertSee('Website Redesign');
        $pmResponse->assertSee('Student Portfolio');
        $pmResponse->assertDontSee('Mobile Banking App');
        $this->assertSame(2, $pmResponse->viewData('stats')['total_projects']);
        $this->assertSame(2, $pmResponse->viewData('stats')['active_projects']);
        $this->assertSame(0, $pmResponse->viewData('stats')['draft_projects']);
        $this->assertSame(2, $pmResponse->viewData('stats')['assigned_members']);

        // PO sees only WEB via product_owner_id.
        $poResponse = $this->actingAs($po)->get(route('dashboard'));
        $poResponse->assertOk();
        $poResponse->assertSee('Website Redesign');
        $poResponse->assertDontSee('Mobile Banking App');
        $poResponse->assertDontSee('Student Portfolio');
        $this->assertSame(1, $poResponse->viewData('stats')['total_projects']);

        // Developer sees WEB and PORT via membership (not MOB).
        $devResponse = $this->actingAs($dev)->get(route('dashboard'));
        $devResponse->assertOk();
        $devResponse->assertSee('Website Redesign');
        $devResponse->assertSee('Student Portfolio');
        $devResponse->assertDontSee('Mobile Banking App');
        $this->assertSame(2, $devResponse->viewData('stats')['total_projects']);

        // QA sees only WEB via membership.
        $qaResponse = $this->actingAs($qa)->get(route('dashboard'));
        $qaResponse->assertOk();
        $qaResponse->assertSee('Website Redesign');
        $qaResponse->assertDontSee('Mobile Banking App');
        $qaResponse->assertDontSee('Student Portfolio');
        $this->assertSame(1, $qaResponse->viewData('stats')['total_projects']);
    }

    public function test_selecting_lite_project_hides_sprints_and_standard_shows_sprints(): void
    {
        $admin = User::factory()->admin()->create();
        $lite = Project::factory()->lite()->active()->create([
            'key' => 'PORT',
            'name' => 'Student Portfolio',
        ]);
        $standard = Project::factory()->standard()->active()->create([
            'key' => 'WEB',
            'name' => 'Website Redesign',
        ]);

        $liteResponse = $this->actingAs($admin)->get(route('dashboard', ['project' => $lite->key]));
        $liteResponse->assertOk();
        $liteResponse->assertSee('Student Portfolio Overview');
        $liteNavKeys = collect($liteResponse->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertNotContains('sprints', $liteNavKeys);
        $this->assertSame(1, $liteResponse->viewData('stats')['total_projects']);

        $standardResponse = $this->actingAs($admin)->get(route('dashboard', ['project' => $standard->key]));
        $standardResponse->assertOk();
        $standardResponse->assertSee('Website Redesign Overview');
        $standardNavKeys = collect($standardResponse->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertContains('sprints', $standardNavKeys);
    }

    public function test_unauthorized_or_unknown_project_query_is_safely_ignored(): void
    {
        $dev = User::factory()->developer()->create();
        $secretProject = Project::factory()->formal()->active()->create([
            'key' => 'SECRET',
            'name' => 'Executive Banking Platform',
        ]);

        $unauthorized = $this->actingAs($dev)->get(route('dashboard', ['project' => $secretProject->key]));
        $unauthorized->assertOk();
        $unauthorized->assertDontSee('Executive Banking Platform');
        $unauthorized->assertDontSee('SECRET');
        $this->assertNull($unauthorized->viewData('currentProject'));
        $this->assertSame(0, $unauthorized->viewData('stats')['total_projects']);

        $missing = $this->actingAs($dev)->get(route('dashboard', ['project' => 'NOPE']));
        $missing->assertOk();
        $this->assertNull($missing->viewData('currentProject'));
    }

    public function test_member_with_only_lite_projects_never_sees_sprints_in_sidebar(): void
    {
        $qa = User::factory()->qa()->create();
        $lite = Project::factory()->lite()->active()->create([
            'key' => 'PORT',
            'name' => 'Student Portfolio',
        ]);
        ProjectMember::factory()->create([
            'project_id' => $lite->id,
            'user_id' => $qa->id,
        ]);

        $response = $this->actingAs($qa)->get(route('dashboard'));
        $response->assertOk();

        $navKeys = collect($response->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();

        $this->assertNotContains('sprints', $navKeys);
    }

    public function test_dashboard_empty_states_render_honestly_without_internal_metadata(): void
    {
        $dev = User::factory()->developer()->create();

        $response = $this->actingAs($dev)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('No projects to display');
        $response->assertSee('You are not assigned to any projects yet.');
        $response->assertSee('No projects');
        $response->assertSee('Restricted');
        $response->assertDontSee('SF-');
        $response->assertDontSee('github.com');
        $response->assertDontSee('AI-LOG');
        $response->assertDontSee("\u{2014}");
        $response->assertDontSee("\u{2013}");

        $admin = User::factory()->role(UserRole::Admin)->create();
        $adminResponse = $this->actingAs($admin)->get(route('dashboard'));
        $adminResponse->assertOk();
        $adminResponse->assertSee('No projects to display');
        $adminResponse->assertSee('Allowed');
    }

    public function test_dashboard_profile_breakdown_matches_database_counts(): void
    {
        $admin = User::factory()->admin()->create();
        Project::factory()->formal()->count(2)->create();
        Project::factory()->standard()->count(1)->create();
        Project::factory()->lite()->count(1)->create();

        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertOk();

        $breakdown = collect($response->viewData('profileBreakdown'))->keyBy(
            fn (array $item): string => $item['profile']->value
        );

        $this->assertSame(2, $breakdown['formal']['count']);
        $this->assertSame(50, $breakdown['formal']['percentage']);
        $this->assertSame(1, $breakdown['standard']['count']);
        $this->assertSame(25, $breakdown['standard']['percentage']);
        $this->assertSame(1, $breakdown['lite']['count']);
        $this->assertSame(25, $breakdown['lite']['percentage']);
    }

    public function test_dashboard_work_item_statistics_and_status_breakdown_respect_role_scoping(): void
    {
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();

        $accessible = Project::factory()->standard()->active()->create([
            'key' => 'APP',
            'name' => 'SprintFlow Core',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create([
            'project_id' => $accessible->id,
            'user_id' => $dev->id,
            'added_by' => $pm->id,
        ]);

        $secret = Project::factory()->formal()->active()->create([
            'key' => 'SEC',
            'name' => 'Secret Initiative',
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);

        // Accessible project items: 1 todo epic, 1 in_progress blocked story, 1 review open bug, 1 done bug, 1 deleted bug.
        WorkItem::factory()->forProject($accessible)->epic()->todo()->create([
            'reporter_id' => $pm->id,
        ]);
        WorkItem::factory()->forProject($accessible)->story()->inProgress()->blocked('Waiting on API', $dev)->create([
            'reporter_id' => $pm->id,
        ]);
        WorkItem::factory()->forProject($accessible)->bug()->review()->create([
            'reporter_id' => $dev->id,
        ]);
        WorkItem::factory()->forProject($accessible)->bug()->done()->create([
            'reporter_id' => $dev->id,
        ]);
        $deletedBug = WorkItem::factory()->forProject($accessible)->bug()->todo()->create([
            'reporter_id' => $dev->id,
        ]);
        $deletedBug->delete();

        // Inaccessible project items must never leak into dev or pm stats.
        WorkItem::factory()->forProject($secret)->bug()->todo()->blocked('External lock', $otherPm)->count(3)->create([
            'reporter_id' => $otherPm->id,
        ]);

        $response = $this->actingAs($dev)->get(route('dashboard', ['project' => $accessible->key]));
        $response->assertOk();

        $workItemStats = $response->viewData('workItemStats');
        $this->assertSame(4, $workItemStats['total_items']);
        $this->assertSame(1, $workItemStats['todo_items']);
        $this->assertSame(1, $workItemStats['in_progress_items']);
        $this->assertSame(1, $workItemStats['review_items']);
        $this->assertSame(1, $workItemStats['done_items']);
        $this->assertSame(1, $workItemStats['blocked_items']);
        $this->assertSame(1, $workItemStats['open_bugs']);
        $this->assertSame(25, $workItemStats['completion_percentage']);

        $statusBreakdown = collect($response->viewData('statusBreakdown'))->keyBy(
            fn (array $entry): string => $entry['status']->value
        );
        $this->assertSame(25, $statusBreakdown['todo']['percentage']);
        $this->assertSame(25, $statusBreakdown['in_progress']['percentage']);
        $this->assertSame(25, $statusBreakdown['review']['percentage']);
        $this->assertSame(25, $statusBreakdown['done']['percentage']);

        $response->assertSee('Work Item Progress');
        $response->assertSee('25%');
        $response->assertSee('1 of 4 done');
        $response->assertSee(route('backlog.index', ['project' => $accessible->key]), false);
        $response->assertSee(route('board.index', ['project' => $accessible->key]), false);
        $response->assertDontSee('WIP limit exceeded');
        $response->assertDontSee('Attention Feed summary');
        $response->assertDontSee('Time Tracking summary');
    }

    public function test_dashboard_work_item_empty_state_and_query_count_do_not_scale_with_items(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->active()->create([
            'key' => 'QRY',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $emptyResponse = $this->actingAs($pm)->get(route('dashboard'));
        $emptyResponse->assertOk();
        $emptyResponse->assertSee('No work items have been created yet in this scope.');
        $this->assertSame(0, $emptyResponse->viewData('workItemStats')['total_items']);
        $this->assertSame(0, $emptyResponse->viewData('workItemStats')['completion_percentage']);

        WorkItem::factory()->forProject($project)->story()->create(['reporter_id' => $pm->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('dashboard'))->assertOk();
        $smallQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        WorkItem::factory()->forProject($project)->task()->count(11)->create(['reporter_id' => $pm->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $expandedResponse = $this->actingAs($pm)->get(route('dashboard'));
        $expandedQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $expandedResponse->assertOk();
        $this->assertSame(12, $expandedResponse->viewData('workItemStats')['total_items']);
        $this->assertSame($smallQueryCount, $expandedQueryCount);
    }

    public function test_mobile_breadcrumb_and_recent_projects_cards_render_cleanly(): void
    {
        $pm = User::factory()->projectManager()->create(['name' => 'Daniel Wilson']);
        $dev = User::factory()->developer()->create();

        $project = Project::factory()->standard()->active()->create([
            'key' => 'MOB',
            'name' => 'Mobile Experience Platform',
            'manager_id' => $pm->id,
            'team_size' => 4,
            'duration_weeks' => 1,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $dev->id,
            'added_by' => $pm->id,
        ]);

        $response = $this->actingAs($pm)->get(route('dashboard', ['project' => $project->key]));
        $response->assertOk();

        // Entire breadcrumb hides below sm while keeping full trail and chevrons from sm upward.
        $response->assertSee('<nav aria-label="Breadcrumb" class="hidden min-w-0 items-center text-sm sm:flex">', false);
        $response->assertSee('<li class="flex min-w-0 items-center gap-1.5">', false);
        $response->assertSee('h-3.5 w-3.5 shrink-0 text-slate-400', false);
        $response->assertDontSee('hidden h-3.5 w-3.5 shrink-0 text-slate-400 sm:inline-block', false);
        $response->assertSee('aria-current="page"', false);

        // Header controls remain intact with tightened mobile project selector width for long keys.
        $response->assertSee('aria-label="Open navigation menu"', false);
        $response->assertSee('max-w-[140px] min-w-0', false);
        $response->assertSee('sm:max-w-[240px]', false);
        $response->assertSee('aria-label="Notifications"', false);
        $response->assertSee('aria-label="User menu"', false);

        // Mobile stacked cards and desktop table both render with complete project info and links.
        $response->assertSee('data-recent-projects-mobile', false);
        $response->assertSee('data-recent-projects-desktop', false);
        $response->assertSee('divide-y divide-border md:hidden', false);
        $response->assertSee('hidden overflow-x-auto md:block', false);
        $response->assertSee('Mobile Experience Platform');
        $response->assertSee('Manager: Daniel Wilson');
        $response->assertSee('1 wk');
        $response->assertSee(route('members.index', ['project' => $project->key]), false);
        $response->assertSee(route('dashboard', ['project' => $project->key]), false);
    }

    public function test_multi_project_dashboard_aggregates_authorized_projects_and_excludes_unauthorized_from_selector(): void
    {
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();

        $projectA = Project::factory()->standard()->active()->create([
            'key' => 'ALP',
            'name' => 'Alpha Portal',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $projectB = Project::factory()->lite()->active()->create([
            'key' => 'BET',
            'name' => 'Beta Microsite',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $secret = Project::factory()->formal()->active()->create([
            'key' => 'HID',
            'name' => 'Hidden Vault',
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);

        WorkItem::factory()->forProject($projectA)->story()->todo()->create(['reporter_id' => $pm->id]);
        WorkItem::factory()->forProject($projectA)->bug()->inProgress()->blocked('Blocked A', $pm)->create(['reporter_id' => $pm->id]);
        WorkItem::factory()->forProject($projectB)->task()->done()->create(['reporter_id' => $pm->id]);
        WorkItem::factory()->forProject($projectB)->bug()->done()->create(['reporter_id' => $pm->id]);
        WorkItem::factory()->forProject($secret)->bug()->todo()->blocked('Secret block', $otherPm)->count(5)->create(['reporter_id' => $otherPm->id]);

        $response = $this->actingAs($pm)->get(route('dashboard'));
        $response->assertOk();

        $stats = $response->viewData('workItemStats');
        $this->assertSame(4, $stats['total_items']);
        $this->assertSame(1, $stats['todo_items']);
        $this->assertSame(1, $stats['in_progress_items']);
        $this->assertSame(0, $stats['review_items']);
        $this->assertSame(2, $stats['done_items']);
        $this->assertSame(1, $stats['blocked_items']);
        $this->assertSame(1, $stats['open_bugs']);
        $this->assertSame(50, $stats['completion_percentage']);

        $response->assertSee('Alpha Portal');
        $response->assertSee('Beta Microsite');
        $response->assertDontSee('Hidden Vault');
        $response->assertDontSee('HID');
        $this->assertSame(
            ['ALP', 'BET'],
            $response->viewData('accessibleProjects')->pluck('key')->all()
        );
    }
}
