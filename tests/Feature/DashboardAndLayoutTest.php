<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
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
}
