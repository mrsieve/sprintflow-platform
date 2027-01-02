<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Sprint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SprintAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sprint_authorization_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_only_admin_and_managing_pm_can_create_sprints_on_non_lite_projects(): void
    {
        $admin = User::factory()->admin()->create();
        $managingPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $project = Project::factory()->standard()->withProductOwner($po)->create([
            'manager_id' => $managingPm->id,
            'created_by' => $otherPm->id,
        ]);

        foreach ([$otherPm, $dev, $qa] as $member) {
            ProjectMember::factory()->create([
                'project_id' => $project->id,
                'user_id' => $member->id,
            ]);
        }

        $this->assertTrue($admin->can('create', [Sprint::class, $project]));
        $this->assertTrue($managingPm->can('create', [Sprint::class, $project]));

        $this->assertFalse($otherPm->can('create', [Sprint::class, $project]));
        $this->assertFalse($po->can('create', [Sprint::class, $project]));
        $this->assertFalse($dev->can('create', [Sprint::class, $project]));
        $this->assertFalse($qa->can('create', [Sprint::class, $project]));
    }

    public function test_sprint_policy_enforces_lifecycle_states_and_read_only_completed_sprints(): void
    {
        $admin = User::factory()->admin()->create();
        $managingPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $outsider = User::factory()->developer()->create();

        $project = Project::factory()->standard()->withProductOwner($po)->create([
            'manager_id' => $managingPm->id,
            'created_by' => $managingPm->id,
        ]);

        foreach ([$otherPm, $dev, $qa] as $member) {
            ProjectMember::factory()->create([
                'project_id' => $project->id,
                'user_id' => $member->id,
            ]);
        }

        $planned = Sprint::factory()->forProject($project)->planned()->create();
        $active = Sprint::factory()->forProject($project)->active()->create();
        $completed = Sprint::factory()->forProject($project)->completed()->create();

        // Admin and managing PM lifecycle matrix.
        foreach ([$admin, $managingPm] as $manager) {
            $this->assertTrue($manager->can('viewAny', [Sprint::class, $project]));

            // Planned sprint.
            $this->assertTrue($manager->can('view', $planned));
            $this->assertTrue($manager->can('update', $planned));
            $this->assertTrue($manager->can('manageItems', $planned));
            $this->assertTrue($manager->can('delete', $planned));
            $this->assertTrue($manager->can('start', $planned));
            $this->assertFalse($manager->can('complete', $planned));

            // Active sprint.
            $this->assertTrue($manager->can('view', $active));
            $this->assertTrue($manager->can('update', $active));
            $this->assertTrue($manager->can('manageItems', $active));
            $this->assertFalse($manager->can('delete', $active));
            $this->assertFalse($manager->can('start', $active));
            $this->assertTrue($manager->can('complete', $active));

            // Completed sprint is strictly read-only.
            $this->assertTrue($manager->can('view', $completed));
            $this->assertFalse($manager->can('update', $completed));
            $this->assertFalse($manager->can('manageItems', $completed));
            $this->assertFalse($manager->can('delete', $completed));
            $this->assertFalse($manager->can('start', $completed));
            $this->assertFalse($manager->can('complete', $completed));
        }

        // Member PM, PO, Dev, and QA are view-only on accessible non-Lite projects.
        foreach ([$otherPm, $po, $dev, $qa] as $viewer) {
            $this->assertTrue($viewer->can('viewAny', [Sprint::class, $project]));
            $this->assertFalse($viewer->can('create', [Sprint::class, $project]));

            foreach ([$planned, $active, $completed] as $sprint) {
                $this->assertTrue($viewer->can('view', $sprint));
                $this->assertFalse($viewer->can('update', $sprint));
                $this->assertFalse($viewer->can('manageItems', $sprint));
                $this->assertFalse($viewer->can('delete', $sprint));
                $this->assertFalse($viewer->can('start', $sprint));
                $this->assertFalse($viewer->can('complete', $sprint));
            }
        }

        // Outsider is completely denied.
        $this->assertFalse($outsider->can('viewAny', [Sprint::class, $project]));
        $this->assertFalse($outsider->can('create', [Sprint::class, $project]));
        foreach ([$planned, $active, $completed] as $sprint) {
            $this->assertFalse($outsider->can('view', $sprint));
            $this->assertFalse($outsider->can('update', $sprint));
            $this->assertFalse($outsider->can('manageItems', $sprint));
            $this->assertFalse($outsider->can('delete', $sprint));
            $this->assertFalse($outsider->can('start', $sprint));
            $this->assertFalse($outsider->can('complete', $sprint));
        }
    }

    public function test_lite_projects_deny_all_sprint_policy_abilities_for_all_roles_including_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $liteProject = Project::factory()->lite()->withProductOwner($po)->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        foreach ([$dev, $qa] as $member) {
            ProjectMember::factory()->create([
                'project_id' => $liteProject->id,
                'user_id' => $member->id,
            ]);
        }

        $planned = Sprint::factory()->forProject($liteProject)->planned()->create();
        $active = Sprint::factory()->forProject($liteProject)->active()->create();
        $completed = Sprint::factory()->forProject($liteProject)->completed()->create();

        foreach ([$admin, $pm, $po, $dev, $qa] as $user) {
            $this->assertFalse($user->can('viewAny', [Sprint::class, $liteProject]));
            $this->assertFalse($user->can('create', [Sprint::class, $liteProject]));

            foreach ([$planned, $active, $completed] as $sprint) {
                $this->assertFalse($user->can('view', $sprint));
                $this->assertFalse($user->can('update', $sprint));
                $this->assertFalse($user->can('manageItems', $sprint));
                $this->assertFalse($user->can('delete', $sprint));
                $this->assertFalse($user->can('start', $sprint));
                $this->assertFalse($user->can('complete', $sprint));
            }
        }
    }

    public function test_inactive_users_are_denied_all_sprint_abilities(): void
    {
        foreach (UserRole::cases() as $role) {
            $inactiveUser = User::factory()->role($role)->inactive()->create();
            $project = Project::factory()->standard()->create([
                'manager_id' => $inactiveUser->id,
                'product_owner_id' => $inactiveUser->id,
                'created_by' => $inactiveUser->id,
            ]);
            ProjectMember::factory()->create([
                'project_id' => $project->id,
                'user_id' => $inactiveUser->id,
            ]);

            $planned = Sprint::factory()->forProject($project)->planned()->create();
            $active = Sprint::factory()->forProject($project)->active()->create();

            $this->assertFalse($inactiveUser->can('viewAny', [Sprint::class, $project]));
            $this->assertFalse($inactiveUser->can('create', [Sprint::class, $project]));
            $this->assertFalse($inactiveUser->can('view', $planned));
            $this->assertFalse($inactiveUser->can('update', $planned));
            $this->assertFalse($inactiveUser->can('manageItems', $planned));
            $this->assertFalse($inactiveUser->can('delete', $planned));
            $this->assertFalse($inactiveUser->can('start', $planned));
            $this->assertFalse($inactiveUser->can('complete', $active));
        }
    }

    public function test_sprint_policy_fails_closed_when_project_relation_is_missing(): void
    {
        $admin = User::factory()->admin()->create();
        $orphanSprint = new Sprint(['name' => 'Orphan Sprint']);

        $this->assertFalse($admin->can('view', $orphanSprint));
        $this->assertFalse($admin->can('update', $orphanSprint));
        $this->assertFalse($admin->can('delete', $orphanSprint));
        $this->assertFalse($admin->can('start', $orphanSprint));
        $this->assertFalse($admin->can('complete', $orphanSprint));
        $this->assertFalse($admin->can('manageItems', $orphanSprint));
    }

    public function test_guarded_sprint_routes_block_lite_projects_unauthorized_roles_and_cross_project_bindings(): void
    {
        Route::middleware(['web', 'auth', 'active'])->scopeBindings()->prefix('/_test/projects/{project}/sprints')->group(function () {
            Route::get('/', static fn (Project $project) => response('ok'))
                ->middleware('can:viewAny,'.Sprint::class.',project');
            Route::post('/', static fn (Project $project) => response('created', 201))
                ->middleware('can:create,'.Sprint::class.',project');
            Route::get('/{sprint}', static fn (Project $project, Sprint $sprint) => response('ok'))
                ->middleware('can:view,sprint');
            Route::put('/{sprint}', static fn (Project $project, Sprint $sprint) => response('ok'))
                ->middleware('can:update,sprint');
            Route::delete('/{sprint}', static fn (Project $project, Sprint $sprint) => response('ok'))
                ->middleware('can:delete,sprint');
            Route::patch('/{sprint}/start', static fn (Project $project, Sprint $sprint) => response('ok'))
                ->middleware('can:start,sprint');
            Route::patch('/{sprint}/complete', static fn (Project $project, Sprint $sprint) => response('ok'))
                ->middleware('can:complete,sprint');
        });

        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $outsider = User::factory()->developer()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $standardProject = Project::factory()->standard()->withProductOwner($po)->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $otherProject = Project::factory()->standard()->create([
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);
        $liteProject = Project::factory()->lite()->withProductOwner($po)->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        foreach ([$dev, $qa] as $member) {
            ProjectMember::factory()->create(['project_id' => $standardProject->id, 'user_id' => $member->id]);
            ProjectMember::factory()->create(['project_id' => $liteProject->id, 'user_id' => $member->id]);
        }

        $planned = Sprint::factory()->forProject($standardProject)->planned()->create();
        $active = Sprint::factory()->forProject($standardProject)->active()->create();
        $completed = Sprint::factory()->forProject($standardProject)->completed()->create();
        $otherSprint = Sprint::factory()->forProject($otherProject)->planned()->create();
        $liteSprint = Sprint::factory()->forProject($liteProject)->planned()->create();

        // Guest redirected to login.
        $this->get("/_test/projects/{$standardProject->id}/sprints")->assertRedirect(route('login'));

        // Inactive Admin logged out and redirected.
        $this->actingAs($inactiveAdmin)
            ->get("/_test/projects/{$standardProject->id}/sprints")
            ->assertRedirect(route('login'));
        $this->assertGuest();

        // Lite project routes return 403 for all five roles including Admin.
        foreach ([$admin, $pm, $po, $dev, $qa] as $user) {
            $this->actingAs($user)->get("/_test/projects/{$liteProject->id}/sprints")->assertForbidden();
            $this->actingAs($user)->post("/_test/projects/{$liteProject->id}/sprints")->assertForbidden();
            $this->actingAs($user)->get("/_test/projects/{$liteProject->id}/sprints/{$liteSprint->id}")->assertForbidden();
            $this->actingAs($user)->put("/_test/projects/{$liteProject->id}/sprints/{$liteSprint->id}")->assertForbidden();
            $this->actingAs($user)->delete("/_test/projects/{$liteProject->id}/sprints/{$liteSprint->id}")->assertForbidden();
            $this->actingAs($user)->patch("/_test/projects/{$liteProject->id}/sprints/{$liteSprint->id}/start")->assertForbidden();
            $this->actingAs($user)->patch("/_test/projects/{$liteProject->id}/sprints/{$liteSprint->id}/complete")->assertForbidden();
        }

        // Standard project: Admin and managing PM can perform valid lifecycle operations.
        foreach ([$admin, $pm] as $manager) {
            $this->actingAs($manager)->get("/_test/projects/{$standardProject->id}/sprints")->assertOk();
            $this->actingAs($manager)->post("/_test/projects/{$standardProject->id}/sprints")->assertCreated();
            $this->actingAs($manager)->put("/_test/projects/{$standardProject->id}/sprints/{$planned->id}")->assertOk();
            $this->actingAs($manager)->patch("/_test/projects/{$standardProject->id}/sprints/{$planned->id}/start")->assertOk();
            $this->actingAs($manager)->delete("/_test/projects/{$standardProject->id}/sprints/{$planned->id}")->assertOk();
            $this->actingAs($manager)->patch("/_test/projects/{$standardProject->id}/sprints/{$active->id}/complete")->assertOk();
            $this->actingAs($manager)->put("/_test/projects/{$standardProject->id}/sprints/{$completed->id}")->assertForbidden();
        }

        // View-only members can view but cannot create or mutate.
        foreach ([$po, $dev, $qa] as $viewer) {
            $this->actingAs($viewer)->get("/_test/projects/{$standardProject->id}/sprints")->assertOk();
            $this->actingAs($viewer)->get("/_test/projects/{$standardProject->id}/sprints/{$planned->id}")->assertOk();
            $this->actingAs($viewer)->post("/_test/projects/{$standardProject->id}/sprints")->assertForbidden();
            $this->actingAs($viewer)->put("/_test/projects/{$standardProject->id}/sprints/{$planned->id}")->assertForbidden();
        }

        // Outsider and non-managing PM are denied.
        foreach ([$otherPm, $outsider] as $denied) {
            $this->actingAs($denied)->get("/_test/projects/{$standardProject->id}/sprints")->assertForbidden();
            $this->actingAs($denied)->post("/_test/projects/{$standardProject->id}/sprints")->assertForbidden();
        }

        // Cross-project sprint binding returns 404.
        $this->actingAs($admin)
            ->get("/_test/projects/{$standardProject->id}/sprints/{$otherSprint->id}")
            ->assertNotFound();
    }

    public function test_production_sprint_routes_are_not_registered_yet(): void
    {
        $this->assertFalse(Route::has('sprints.index'));
    }
}
