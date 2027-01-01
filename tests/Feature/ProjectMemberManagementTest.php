<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_management_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_guest_and_inactive_user_cannot_access_members_routes(): void
    {
        $project = Project::factory()->create();
        $member = User::factory()->developer()->create();
        $membership = ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $member->id,
        ]);

        $this->get(route('members.index'))->assertRedirect(route('login'));
        $this->post(route('projects.members.store', $project), ['user_id' => $member->id])
            ->assertRedirect(route('login'));
        $this->delete(route('projects.members.destroy', [$project, $membership]))
            ->assertRedirect(route('login'));

        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $this->actingAs($inactiveAdmin)->get(route('members.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_members_navigation_is_enabled_and_active_without_soon_badge(): void
    {
        $project = Project::factory()->standard()->create();

        foreach (UserRole::cases() as $role) {
            $user = User::factory()->role($role)->create();
            if (in_array($role, [UserRole::Developer, UserRole::QA], true)) {
                ProjectMember::factory()->create([
                    'project_id' => $project->id,
                    'user_id' => $user->id,
                ]);
            }

            $response = $this->actingAs($user)->get(route('members.index'));
            $response->assertOk();

            $membersNav = collect($response->viewData('navigationGroups'))
                ->flatMap(fn (array $group) => $group['items'])
                ->firstWhere('key', 'members');

            $this->assertNotNull($membersNav);
            $this->assertTrue($membersNav['enabled']);
            $this->assertTrue($membersNav['active']);
            $this->assertSame(route('members.index'), $membersNav['url']);
        }
    }

    public function test_admin_and_managing_pm_can_add_eligible_members_and_update_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create(['name' => 'Ethan Parker', 'email' => 'ethan@sprintflow.test']);
        $qa = User::factory()->qa()->create(['name' => 'Olivia Davis', 'email' => 'olivia@sprintflow.test']);

        $project = Project::factory()->standard()->draft()->create([
            'key' => 'ECP',
            'name' => 'E-Commerce Platform',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        // Managing PM adds Developer.
        $this->actingAs($pm)
            ->post(route('projects.members.store', $project), ['user_id' => $dev->id])
            ->assertRedirect(route('members.index', ['project' => 'ECP']))
            ->assertSessionHas('success');

        $devMembership = ProjectMember::query()
            ->where('project_id', $project->id)
            ->where('user_id', $dev->id)
            ->firstOrFail();

        $this->assertSame($pm->id, $devMembership->added_by);
        $this->assertNotNull($devMembership->joined_at);

        // Admin adds QA from project detail page.
        $this->actingAs($admin)
            ->post(route('projects.members.store', $project), [
                'user_id' => $qa->id,
                'return_to' => 'project',
            ])
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('success');

        $qaMembership = ProjectMember::query()
            ->where('project_id', $project->id)
            ->where('user_id', $qa->id)
            ->firstOrFail();

        $this->assertSame($admin->id, $qaMembership->added_by);

        // Developer and QA can now view the assigned project.
        $this->actingAs($dev)->get(route('projects.show', $project))->assertOk();
        $this->actingAs($qa)->get(route('projects.show', $project))->assertOk();

        // Dashboard and Projects listing reflect accurate member counts.
        $dashboard = $this->actingAs($admin)->get(route('dashboard'));
        $dashboard->assertOk();
        $this->assertSame(2, $dashboard->viewData('stats')['assigned_members']);

        $projectsIndex = $this->actingAs($admin)->get(route('projects.index'));
        $projectsIndex->assertOk();
        $projectsIndex->assertSee(route('members.index', ['project' => 'ECP']), false);
        $this->assertSame(2, $projectsIndex->viewData('projects')->first()->memberships_count);

        // Members page shows avatar initials, name, email, role badge, and clean UI.
        $membersPage = $this->actingAs($pm)->get(route('members.index', ['project' => 'ECP']));
        $membersPage->assertOk();
        $membersPage->assertSee('Ethan Parker');
        $membersPage->assertSee('ethan@sprintflow.test');
        $membersPage->assertSee('EP');
        $membersPage->assertSee('Developer');
        $membersPage->assertSee('Olivia Davis');
        $membersPage->assertSee('QA');
        $membersPage->assertDontSee('SF-');
        $membersPage->assertDontSee('github.com');
        $membersPage->assertDontSee('AI-LOG');
        $membersPage->assertDontSee("\u{2014}");
        $membersPage->assertDontSee("\u{2013}");
    }

    public function test_duplicate_inactive_and_nonexistent_memberships_are_rejected(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $inactiveDev = User::factory()->developer()->inactive()->create(['name' => 'Inactive Person']);

        $project = Project::factory()->standard()->create([
            'key' => 'DUP',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $dev->id,
            'added_by' => $pm->id,
        ]);

        // Duplicate rejected.
        $this->actingAs($pm)
            ->from(route('members.index', ['project' => 'DUP']))
            ->post(route('projects.members.store', $project), ['user_id' => $dev->id])
            ->assertRedirect(route('members.index', ['project' => 'DUP']))
            ->assertSessionHasErrors('user_id');

        // Inactive user rejected.
        $this->actingAs($pm)
            ->post(route('projects.members.store', $project), ['user_id' => $inactiveDev->id])
            ->assertSessionHasErrors('user_id');

        // Nonexistent user rejected.
        $this->actingAs($pm)
            ->post(route('projects.members.store', $project), ['user_id' => 999999])
            ->assertSessionHasErrors('user_id');

        // Inactive user is never listed in eligibleUsers picker.
        $page = $this->actingAs($pm)->get(route('members.index', ['project' => 'DUP']));
        $page->assertOk();
        $eligibleIds = $page->viewData('eligibleUsers')->pluck('id')->all();
        $this->assertNotContains($inactiveDev->id, $eligibleIds);
        $this->assertNotContains($dev->id, $eligibleIds);

        $this->assertSame(1, ProjectMember::query()->where('project_id', $project->id)->count());
    }

    public function test_role_based_access_and_no_unauthorized_global_user_listing(): void
    {
        $ownerPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $unassignedUser = User::factory()->developer()->create(['name' => 'Secret Unassigned User']);

        $projectA = Project::factory()->standard()->withProductOwner($po)->create([
            'key' => 'PRJA',
            'name' => 'Alpha Project',
            'manager_id' => $ownerPm->id,
            'created_by' => $ownerPm->id,
        ]);
        $projectB = Project::factory()->standard()->create([
            'key' => 'PRJB',
            'name' => 'Beta Project',
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);

        $memberA = ProjectMember::factory()->create(['project_id' => $projectA->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $projectB->id, 'user_id' => $qa->id]);

        // Developer sees Alpha only, cannot manage or see global unassigned users.
        $devPage = $this->actingAs($dev)->get(route('members.index', ['project' => 'PRJA']));
        $devPage->assertOk();
        $devPage->assertSee($dev->name);
        $devPage->assertDontSee('Secret Unassigned User');
        $devPage->assertDontSee('Add Member');
        $this->assertTrue($devPage->viewData('eligibleUsers')->isEmpty());

        // Developer querying unauthorized project key gets safely ignored without leak.
        $devSecret = $this->actingAs($dev)->get(route('members.index', ['project' => 'PRJB']));
        $devSecret->assertOk();
        $devSecret->assertDontSee('Beta Project');
        $devSecret->assertDontSee($qa->name);
        $this->assertNull($devSecret->viewData('currentProject'));

        // PO, Dev, QA, and non-managing PM cannot add or remove members on PRJA.
        foreach ([$otherPm, $po, $dev, $qa] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->post(route('projects.members.store', $projectA), ['user_id' => $unassignedUser->id])
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->delete(route('projects.members.destroy', [$projectA, $memberA]))
                ->assertForbidden();
        }

        // PO can view PRJA memberships without global user list.
        $poPage = $this->actingAs($po)->get(route('members.index', ['project' => 'PRJA']));
        $poPage->assertOk();
        $poPage->assertDontSee('Secret Unassigned User');
        $this->assertTrue($poPage->viewData('eligibleUsers')->isEmpty());

        $this->assertDatabaseHas('project_members', ['id' => $memberA->id]);
    }

    public function test_removing_member_revokes_access_preserves_user_and_ownership(): void
    {
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();

        $project = Project::factory()->standard()->withProductOwner($po)->create([
            'key' => 'REM',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $devMembership = ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $dev->id,
            'added_by' => $pm->id,
        ]);

        $poMembership = ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $po->id,
            'added_by' => $pm->id,
        ]);

        // Before removal, Developer has access.
        $this->actingAs($dev)->get(route('projects.show', $project))->assertOk();

        // Remove Developer.
        $this->actingAs($pm)
            ->delete(route('projects.members.destroy', [$project, $devMembership]))
            ->assertRedirect(route('members.index', ['project' => 'REM']))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('project_members', ['id' => $devMembership->id]);
        $this->assertDatabaseHas('users', ['id' => $dev->id, 'is_active' => 1]);

        // Access immediately revoked for Developer.
        $this->actingAs($dev)->get(route('projects.show', $project))->assertForbidden();
        $devDashboard = $this->actingAs($dev)->get(route('dashboard'));
        $this->assertSame(0, $devDashboard->viewData('stats')['total_projects']);

        // Removing explicit PO membership does not change project manager_id or product_owner_id.
        $this->actingAs($pm)
            ->delete(route('projects.members.destroy', [$project, $poMembership]))
            ->assertRedirect(route('members.index', ['project' => 'REM']));

        $freshProject = $project->fresh();
        $this->assertSame($pm->id, $freshProject->manager_id);
        $this->assertSame($po->id, $freshProject->product_owner_id);
        $this->assertDatabaseHas('users', ['id' => $po->id]);

        // Dashboard member count decremented to 0.
        $pmDashboard = $this->actingAs($pm)->get(route('dashboard'));
        $this->assertSame(0, $pmDashboard->viewData('stats')['assigned_members']);
    }

    public function test_cross_project_member_deletion_returns_not_found(): void
    {
        $admin = User::factory()->admin()->create();
        $dev = User::factory()->developer()->create();

        $projectA = Project::factory()->create(['key' => 'XPA']);
        $projectB = Project::factory()->create(['key' => 'XPB']);

        $membershipB = ProjectMember::factory()->create([
            'project_id' => $projectB->id,
            'user_id' => $dev->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('projects.members.destroy', [$projectA, $membershipB]))
            ->assertNotFound();

        $this->assertDatabaseHas('project_members', ['id' => $membershipB->id]);
    }

    public function test_search_and_role_filters_work_safely_with_wildcard_escaping(): void
    {
        $admin = User::factory()->admin()->create();
        $dev = User::factory()->developer()->create(['name' => 'Alpha Coder', 'email' => 'alpha_100%@sprintflow.test']);
        $qa = User::factory()->qa()->create(['name' => 'Beta Tester', 'email' => 'beta@sprintflow.test']);

        $project = Project::factory()->standard()->create(['key' => 'FLT']);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $qa->id]);

        // Role filter.
        $roleFiltered = $this->actingAs($admin)->get(route('members.index', ['project' => 'FLT', 'role' => 'qa']));
        $roleFiltered->assertOk();
        $this->assertSame([$qa->id], $roleFiltered->viewData('memberships')->pluck('user_id')->all());

        // Literal % wildcard does not match everything.
        $wildcardFiltered = $this->actingAs($admin)->get(route('members.index', ['project' => 'FLT', 'search' => '100%']));
        $wildcardFiltered->assertOk();
        $this->assertSame([$dev->id], $wildcardFiltered->viewData('memberships')->pluck('user_id')->all());
    }

    public function test_lite_project_selected_on_members_page_hides_sprints_for_all_roles(): void
    {
        $lite = Project::factory()->lite()->active()->create(['key' => 'LTM', 'name' => 'Lite App']);
        $standard = Project::factory()->standard()->active()->create(['key' => 'STM', 'name' => 'Standard App']);

        foreach (UserRole::cases() as $role) {
            $user = User::factory()->role($role)->create();
            if (in_array($role, [UserRole::Developer, UserRole::QA], true)) {
                ProjectMember::factory()->create(['project_id' => $lite->id, 'user_id' => $user->id]);
                ProjectMember::factory()->create(['project_id' => $standard->id, 'user_id' => $user->id]);
            }

            if ($role === UserRole::ProjectManager) {
                $lite->forceFill(['manager_id' => $user->id])->save();
            }

            if ($role === UserRole::ProductOwner) {
                $lite->forceFill(['product_owner_id' => $user->id])->save();
            }

            $response = $this->actingAs($user)->get(route('members.index', ['project' => 'LTM']));
            $response->assertOk();
            $response->assertSee('Lite projects hide the Sprints page');

            $navKeys = collect($response->viewData('navigationGroups'))
                ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
                ->all();
            $this->assertNotContains('sprints', $navKeys);
        }
    }
}
