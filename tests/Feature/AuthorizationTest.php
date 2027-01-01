<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorization_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_admin_permissions_respect_business_invariants(): void
    {
        $admin = User::factory()->admin()->create();
        $otherUser = User::factory()->developer()->create();

        $standardDraft = Project::factory()->standard()->draft()->create();
        $standardActive = Project::factory()->standard()->active()->create();
        $liteDraft = Project::factory()->lite()->draft()->create();

        $this->assertTrue(Gate::forUser($admin)->allows('access-admin'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-users'));
        $this->assertTrue(Gate::forUser($admin)->allows('create-projects'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-projects'));
        $this->assertTrue(Gate::forUser($admin)->allows('manage-sprints'));

        $this->assertTrue($admin->can('viewAny', Project::class));
        $this->assertTrue($admin->can('create', Project::class));
        $this->assertTrue($admin->can('view', $standardDraft));
        $this->assertTrue($admin->can('update', $standardDraft));
        $this->assertTrue($admin->can('delete', $standardDraft));
        $this->assertTrue($admin->can('delete', $standardActive));
        $this->assertTrue($admin->can('overrideProfile', $standardDraft));
        $this->assertTrue($admin->can('activate', $standardDraft));
        $this->assertFalse($admin->can('activate', $standardActive));
        $this->assertTrue($admin->can('manageMembers', $standardDraft));
        $this->assertTrue($admin->can('manageBoardSettings', $standardDraft));
        $this->assertTrue($admin->can('viewSprints', $standardDraft));
        $this->assertTrue($admin->can('manageSprints', $standardDraft));

        // Lite projects block sprint viewing and management even for Admin.
        $this->assertTrue($admin->can('view', $liteDraft));
        $this->assertFalse($admin->can('viewSprints', $liteDraft));
        $this->assertFalse($admin->can('manageSprints', $liteDraft));

        // Admin can manage other users, but cannot demote, deactivate, or delete self.
        $this->assertTrue($admin->can('viewAny', User::class));
        $this->assertTrue($admin->can('create', User::class));
        $this->assertTrue($admin->can('updateRole', $otherUser));
        $this->assertTrue($admin->can('updateActiveStatus', $otherUser));
        $this->assertTrue($admin->can('delete', $otherUser));
        $this->assertTrue($admin->can('view', $admin));
        $this->assertTrue($admin->can('update', $admin));
        $this->assertFalse($admin->can('updateRole', $admin));
        $this->assertFalse($admin->can('updateActiveStatus', $admin));
        $this->assertFalse($admin->can('delete', $admin));
    }

    public function test_project_manager_can_only_manage_projects_where_manager_id_matches(): void
    {
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $targetUser = User::factory()->developer()->create();

        $managedDraft = Project::factory()->standard()->draft()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $managedActive = Project::factory()->standard()->active()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $managedLite = Project::factory()->lite()->draft()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $createdByPmButReassigned = Project::factory()->standard()->draft()->create([
            'manager_id' => $otherPm->id,
            'created_by' => $pm->id,
        ]);
        $memberProject = Project::factory()->standard()->draft()->create([
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);
        ProjectMember::factory()->create([
            'project_id' => $memberProject->id,
            'user_id' => $pm->id,
        ]);
        $unrelated = Project::factory()->standard()->draft()->create([
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);

        // Gates: no global admin or user management privileges.
        $this->assertFalse(Gate::forUser($pm)->allows('access-admin'));
        $this->assertFalse(Gate::forUser($pm)->allows('manage-users'));
        $this->assertTrue(Gate::forUser($pm)->allows('create-projects'));
        $this->assertTrue(Gate::forUser($pm)->allows('manage-projects'));
        $this->assertTrue(Gate::forUser($pm)->allows('manage-sprints'));

        // Managed Draft project: allowed except delete.
        $this->assertTrue($pm->can('create', Project::class));
        $this->assertTrue($pm->can('view', $managedDraft));
        $this->assertTrue($pm->can('update', $managedDraft));
        $this->assertTrue($pm->can('overrideProfile', $managedDraft));
        $this->assertTrue($pm->can('activate', $managedDraft));
        $this->assertTrue($pm->can('manageMembers', $managedDraft));
        $this->assertTrue($pm->can('manageBoardSettings', $managedDraft));
        $this->assertTrue($pm->can('viewSprints', $managedDraft));
        $this->assertTrue($pm->can('manageSprints', $managedDraft));
        $this->assertFalse($pm->can('delete', $managedDraft));

        // Managed Active project: cannot re-activate or delete.
        $this->assertFalse($pm->can('activate', $managedActive));
        $this->assertFalse($pm->can('delete', $managedActive));

        // Managed Lite project: sprint operations blocked.
        $this->assertTrue($pm->can('view', $managedLite));
        $this->assertFalse($pm->can('viewSprints', $managedLite));
        $this->assertFalse($pm->can('manageSprints', $managedLite));

        // Created or member project (not manager_id): view only.
        foreach ([$createdByPmButReassigned, $memberProject] as $viewOnlyProject) {
            $this->assertTrue($pm->can('view', $viewOnlyProject));
            $this->assertTrue($pm->can('viewSprints', $viewOnlyProject));
            $this->assertFalse($pm->can('update', $viewOnlyProject));
            $this->assertFalse($pm->can('delete', $viewOnlyProject));
            $this->assertFalse($pm->can('overrideProfile', $viewOnlyProject));
            $this->assertFalse($pm->can('activate', $viewOnlyProject));
            $this->assertFalse($pm->can('manageMembers', $viewOnlyProject));
            $this->assertFalse($pm->can('manageBoardSettings', $viewOnlyProject));
            $this->assertFalse($pm->can('manageSprints', $viewOnlyProject));
        }

        // Unrelated project: completely denied.
        $this->assertFalse($pm->can('view', $unrelated));
        $this->assertFalse($pm->can('viewSprints', $unrelated));
        $this->assertFalse($pm->can('update', $unrelated));
        $this->assertFalse($pm->can('manageMembers', $unrelated));
        $this->assertFalse($pm->can('manageSprints', $unrelated));

        // User management denied; self profile view/update allowed.
        $this->assertFalse($pm->can('viewAny', User::class));
        $this->assertFalse($pm->can('create', User::class));
        $this->assertFalse($pm->can('view', $targetUser));
        $this->assertFalse($pm->can('updateRole', $targetUser));
        $this->assertTrue($pm->can('view', $pm));
        $this->assertTrue($pm->can('update', $pm));
    }

    public function test_product_owner_can_view_owned_or_member_projects_only(): void
    {
        $po = User::factory()->productOwner()->create();
        $owned = Project::factory()->standard()->draft()->withProductOwner($po)->create();
        $ownedLite = Project::factory()->lite()->draft()->withProductOwner($po)->create();
        $memberProject = Project::factory()->formal()->draft()->create();
        $unrelated = Project::factory()->standard()->draft()->create();

        ProjectMember::factory()->create([
            'project_id' => $memberProject->id,
            'user_id' => $po->id,
        ]);

        $this->assertFalse(Gate::forUser($po)->allows('access-admin'));
        $this->assertFalse(Gate::forUser($po)->allows('manage-users'));
        $this->assertFalse(Gate::forUser($po)->allows('create-projects'));
        $this->assertFalse(Gate::forUser($po)->allows('manage-projects'));
        $this->assertFalse(Gate::forUser($po)->allows('manage-sprints'));
        $this->assertTrue(Gate::forUser($po)->allows('view-attention-feed'));
        $this->assertTrue(Gate::forUser($po)->allows('view-time-tracking'));
        $this->assertTrue(Gate::forUser($po)->allows('view-members'));

        $this->assertTrue($po->can('viewAny', Project::class));
        $this->assertFalse($po->can('create', Project::class));

        foreach ([$owned, $memberProject] as $accessible) {
            $this->assertTrue($po->can('view', $accessible));
            $this->assertTrue($po->can('viewSprints', $accessible));
            $this->assertFalse($po->can('update', $accessible));
            $this->assertFalse($po->can('delete', $accessible));
            $this->assertFalse($po->can('overrideProfile', $accessible));
            $this->assertFalse($po->can('activate', $accessible));
            $this->assertFalse($po->can('manageMembers', $accessible));
            $this->assertFalse($po->can('manageBoardSettings', $accessible));
            $this->assertFalse($po->can('manageSprints', $accessible));
        }

        $this->assertTrue($po->can('view', $ownedLite));
        $this->assertFalse($po->can('viewSprints', $ownedLite));

        $this->assertFalse($po->can('view', $unrelated));
        $this->assertFalse($po->can('viewSprints', $unrelated));
    }

    public function test_developer_and_qa_can_only_access_assigned_projects(): void
    {
        foreach ([UserRole::Developer, UserRole::QA] as $role) {
            $user = User::factory()->role($role)->create();
            $otherUser = User::factory()->developer()->create();

            $assignedStandard = Project::factory()->standard()->draft()->create();
            $assignedLite = Project::factory()->lite()->draft()->create();
            $unassigned = Project::factory()->standard()->draft()->create();

            ProjectMember::factory()->create([
                'project_id' => $assignedStandard->id,
                'user_id' => $user->id,
            ]);
            ProjectMember::factory()->create([
                'project_id' => $assignedLite->id,
                'user_id' => $user->id,
            ]);

            $this->assertFalse(Gate::forUser($user)->allows('access-admin'));
            $this->assertFalse(Gate::forUser($user)->allows('manage-users'));
            $this->assertFalse(Gate::forUser($user)->allows('create-projects'));
            $this->assertFalse(Gate::forUser($user)->allows('manage-projects'));
            $this->assertFalse(Gate::forUser($user)->allows('manage-sprints'));
            $this->assertFalse($user->can('create', Project::class));

            $this->assertTrue($user->can('view', $assignedStandard));
            $this->assertTrue($user->can('viewSprints', $assignedStandard));
            $this->assertFalse($user->can('update', $assignedStandard));
            $this->assertFalse($user->can('delete', $assignedStandard));
            $this->assertFalse($user->can('overrideProfile', $assignedStandard));
            $this->assertFalse($user->can('activate', $assignedStandard));
            $this->assertFalse($user->can('manageMembers', $assignedStandard));
            $this->assertFalse($user->can('manageBoardSettings', $assignedStandard));
            $this->assertFalse($user->can('manageSprints', $assignedStandard));

            $this->assertTrue($user->can('view', $assignedLite));
            $this->assertFalse($user->can('viewSprints', $assignedLite));
            $this->assertFalse($user->can('manageSprints', $assignedLite));

            $this->assertFalse($user->can('view', $unassigned));
            $this->assertFalse($user->can('viewSprints', $unassigned));

            // User policy: self only, no role or global user access.
            $this->assertFalse($user->can('viewAny', User::class));
            $this->assertFalse($user->can('create', User::class));
            $this->assertTrue($user->can('view', $user));
            $this->assertTrue($user->can('update', $user));
            $this->assertFalse($user->can('view', $otherUser));
            $this->assertFalse($user->can('update', $otherUser));
            $this->assertFalse($user->can('updateRole', $user));
            $this->assertFalse($user->can('updateRole', $otherUser));
            $this->assertFalse($user->can('updateActiveStatus', $otherUser));
            $this->assertFalse($user->can('delete', $otherUser));
        }
    }

    public function test_project_member_policy_enforces_project_access_and_management(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $outsiderQa = User::factory()->qa()->create();

        $project = Project::factory()->withProductOwner($po)->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $membership = ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $dev->id,
        ]);

        // View memberships.
        foreach ([$admin, $pm, $po, $dev] as $allowedViewer) {
            $this->assertTrue($allowedViewer->can('viewAny', [ProjectMember::class, $project]));
            $this->assertTrue($allowedViewer->can('view', $membership));
        }

        foreach ([$otherPm, $outsiderQa] as $deniedViewer) {
            $this->assertFalse($deniedViewer->can('viewAny', [ProjectMember::class, $project]));
            $this->assertFalse($deniedViewer->can('view', $membership));
        }

        // Create and delete memberships.
        foreach ([$admin, $pm] as $manager) {
            $this->assertTrue($manager->can('create', [ProjectMember::class, $project]));
            $this->assertTrue($manager->can('delete', $membership));
        }

        foreach ([$otherPm, $po, $dev, $outsiderQa] as $deniedManager) {
            $this->assertFalse($deniedManager->can('create', [ProjectMember::class, $project]));
            $this->assertFalse($deniedManager->can('delete', $membership));
        }
    }

    public function test_inactive_users_are_denied_all_gates_and_policies(): void
    {
        foreach (UserRole::cases() as $role) {
            $inactiveUser = User::factory()->role($role)->inactive()->create();
            $otherUser = User::factory()->developer()->create();
            $project = Project::factory()->standard()->draft()->create([
                'manager_id' => $inactiveUser->id,
                'product_owner_id' => $inactiveUser->id,
                'created_by' => $inactiveUser->id,
            ]);
            $membership = ProjectMember::factory()->create([
                'project_id' => $project->id,
                'user_id' => $inactiveUser->id,
            ]);

            foreach ([
                'access-admin',
                'manage-users',
                'create-projects',
                'manage-projects',
                'manage-sprints',
                'view-attention-feed',
                'view-time-tracking',
                'view-members',
            ] as $gate) {
                $this->assertFalse(Gate::forUser($inactiveUser)->allows($gate));
            }

            $this->assertFalse($inactiveUser->can('viewAny', Project::class));
            $this->assertFalse($inactiveUser->can('create', Project::class));
            $this->assertFalse($inactiveUser->can('view', $project));
            $this->assertFalse($inactiveUser->can('update', $project));
            $this->assertFalse($inactiveUser->can('delete', $project));
            $this->assertFalse($inactiveUser->can('manageMembers', $project));
            $this->assertFalse($inactiveUser->can('viewSprints', $project));
            $this->assertFalse($inactiveUser->can('manageSprints', $project));
            $this->assertFalse($inactiveUser->can('view', $membership));
            $this->assertFalse($inactiveUser->can('delete', $membership));
            $this->assertFalse($inactiveUser->can('view', $inactiveUser));
            $this->assertFalse($inactiveUser->can('update', $inactiveUser));
            $this->assertFalse($inactiveUser->can('updateRole', $otherUser));
        }
    }

    public function test_role_middleware_enforces_server_side_http_access(): void
    {
        Route::middleware(['web', 'auth', 'active', 'role:admin,project_manager'])
            ->get('/_test/pm-only', static fn () => response('ok'));

        Route::middleware(['web', 'role:admin'])
            ->get('/_test/standalone-admin', static fn () => response('ok'));

        Route::middleware(['web', 'auth', 'active', 'role:unknown_role'])
            ->get('/_test/invalid-role', static fn () => response('ok'));

        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        // Guest redirected to login.
        $this->get('/_test/pm-only')->assertRedirect(route('login'));

        // Standalone role middleware fails closed without auth.
        $this->get('/_test/standalone-admin')->assertForbidden();

        // Inactive admin logged out and redirected.
        $this->actingAs($inactiveAdmin)
            ->get('/_test/pm-only')
            ->assertRedirect(route('login'));
        $this->assertGuest();

        // Allowed roles succeed.
        $this->actingAs($admin)->get('/_test/pm-only')->assertOk();
        $this->actingAs($pm)->get('/_test/pm-only')->assertOk();

        // Disallowed roles receive 403 Forbidden.
        $this->actingAs($po)->get('/_test/pm-only')->assertForbidden();
        $this->actingAs($dev)->get('/_test/pm-only')->assertForbidden();
        $this->actingAs($qa)->get('/_test/pm-only')->assertForbidden();

        // Invalid role specification fails closed.
        $this->actingAs($admin)->get('/_test/invalid-role')->assertForbidden();
    }

    public function test_developer_and_qa_remain_restricted_to_memberships_even_if_referenced_as_leads(): void
    {
        foreach ([UserRole::Developer, UserRole::QA] as $role) {
            $user = User::factory()->role($role)->create();
            $project = Project::factory()->standard()->create([
                'manager_id' => $user->id,
                'product_owner_id' => $user->id,
                'created_by' => $user->id,
            ]);

            $this->assertFalse($user->can('view', $project));
            $this->assertFalse($user->can('update', $project));
            $this->assertFalse($user->can('activate', $project));
            $this->assertFalse($user->can('manageMembers', $project));
            $this->assertFalse(
                Project::query()->accessibleBy($user)->whereKey($project->id)->exists()
            );
        }
    }
}
