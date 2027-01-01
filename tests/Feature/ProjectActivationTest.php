<?php

namespace Tests\Feature;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Services\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectActivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_activation_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_guest_and_inactive_user_cannot_activate_projects(): void
    {
        $project = Project::factory()->draft()->create();

        $this->patch(route('projects.activate', $project))
            ->assertRedirect(route('login'));

        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $this->actingAs($inactiveAdmin)
            ->patch(route('projects.activate', $project))
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(ProjectStatus::Draft, $project->fresh()->status);
        $this->assertNull($project->fresh()->activated_at);
    }

    public function test_admin_can_activate_valid_draft_project_without_explicit_members(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();

        $project = Project::factory()->standard()->draft()->create([
            'key' => 'ACT1',
            'name' => 'Core Portal',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $showResponse = $this->actingAs($admin)->get(route('projects.show', $project));
        $showResponse->assertOk();
        $showResponse->assertSee('Activate Project');
        $showResponse->assertSee('0 members');

        $response = $this->actingAs($admin)
            ->patch(route('projects.activate', $project));

        $response->assertRedirect(route('projects.show', $project));
        $response->assertSessionHas('success', 'Project ACT1 has been activated.');

        $fresh = $project->fresh();
        $this->assertSame(ProjectStatus::Active, $fresh->status);
        $this->assertNotNull($fresh->activated_at);
        $this->assertSame(ProjectProfile::Standard, $fresh->profile);
        $this->assertSame(ProjectProfile::Standard, $fresh->suggested_profile);

        // Dashboard stats reflect the activation immediately.
        $dashboard = $this->actingAs($admin)->get(route('dashboard'));
        $dashboard->assertOk();
        $this->assertSame(1, $dashboard->viewData('stats')['active_projects']);
        $this->assertSame(0, $dashboard->viewData('stats')['draft_projects']);
    }

    public function test_managing_project_manager_can_activate_draft_project(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->formal()->draft()->create([
            'key' => 'PMACT',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
            'profile' => ProjectProfile::Standard->value,
            'suggested_profile' => ProjectProfile::Formal->value,
            'profile_override_reason' => 'Approved lighter process for internal pilot.',
        ]);

        $response = $this->actingAs($pm)->patch(route('projects.activate', $project));
        $response->assertRedirect(route('projects.show', $project));

        $fresh = $project->fresh();
        $this->assertSame(ProjectStatus::Active, $fresh->status);
        $this->assertNotNull($fresh->activated_at);
        $this->assertSame(ProjectProfile::Formal, $fresh->suggested_profile);
        $this->assertSame(ProjectProfile::Standard, $fresh->profile);
        $this->assertSame('Approved lighter process for internal pilot.', $fresh->profile_override_reason);
    }

    public function test_repeated_activation_is_prevented(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->draft()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $this->actingAs($pm)->patch(route('projects.activate', $project))
            ->assertRedirect(route('projects.show', $project));

        $originalActivatedAt = $project->fresh()->activated_at;

        // Second attempt rejected for both managing PM and Admin.
        $this->actingAs($pm)->patch(route('projects.activate', $project))->assertForbidden();
        $this->actingAs($admin)->patch(route('projects.activate', $project))->assertForbidden();

        $this->assertEquals($originalActivatedAt, $project->fresh()->activated_at);

        // Button no longer shown once Active.
        $this->actingAs($admin)
            ->get(route('projects.show', $project))
            ->assertOk()
            ->assertDontSee('Activate Project');
    }

    public function test_unauthorized_roles_cannot_activate_projects(): void
    {
        $ownerPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $project = Project::factory()->standard()->draft()->withProductOwner($po)->create([
            'manager_id' => $ownerPm->id,
            'created_by' => $otherPm->id,
        ]);

        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $qa->id]);

        foreach ([$otherPm, $po, $dev, $qa] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->patch(route('projects.activate', $project))
                ->assertForbidden();

            $this->actingAs($unauthorized)
                ->get(route('projects.show', $project))
                ->assertOk()
                ->assertDontSee('Activate Project');
        }

        $this->assertSame(ProjectStatus::Draft, $project->fresh()->status);
        $this->assertNull($project->fresh()->activated_at);
    }

    public function test_activation_rejects_draft_project_with_missing_override_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $project = Project::factory()->formal()->draft()->create([
            'suggested_profile' => ProjectProfile::Formal->value,
            'profile' => ProjectProfile::Standard->value,
            'profile_override_reason' => '   ',
        ]);

        $response = $this->actingAs($admin)
            ->from(route('projects.show', $project))
            ->patch(route('projects.activate', $project));

        $response->assertRedirect(route('projects.show', $project));
        $response->assertSessionHasErrors('activation');
        $this->assertSame(ProjectStatus::Draft, $project->fresh()->status);
        $this->assertNull($project->fresh()->activated_at);
    }

    public function test_activation_rejects_draft_project_with_inactive_manager(): void
    {
        $admin = User::factory()->admin()->create();
        $inactivePm = User::factory()->projectManager()->inactive()->create();

        $project = Project::factory()->standard()->draft()->create([
            'manager_id' => $inactivePm->id,
            'created_by' => $admin->id,
        ]);

        $checklist = app(ProjectService::class)->activationChecklist($project);
        $this->assertFalse($checklist['can_activate']);

        $response = $this->actingAs($admin)
            ->from(route('projects.show', $project))
            ->patch(route('projects.activate', $project));

        $response->assertRedirect(route('projects.show', $project));
        $response->assertSessionHasErrors('activation');
        $this->assertSame(ProjectStatus::Draft, $project->fresh()->status);
        $this->assertNull($project->fresh()->activated_at);
    }

    public function test_activation_rejects_draft_project_with_invalid_dates_or_objective(): void
    {
        $admin = User::factory()->admin()->create();

        $badDates = Project::factory()->standard()->draft()->create([
            'start_date' => '2027-03-10',
            'end_date' => '2027-03-01',
        ]);

        $this->actingAs($admin)
            ->from(route('projects.show', $badDates))
            ->patch(route('projects.activate', $badDates))
            ->assertSessionHasErrors('activation');
        $this->assertSame(ProjectStatus::Draft, $badDates->fresh()->status);

        $emptyObjective = Project::factory()->standard()->draft()->create([
            'objective' => '   ',
        ]);

        $this->actingAs($admin)
            ->from(route('projects.show', $emptyObjective))
            ->patch(route('projects.activate', $emptyObjective))
            ->assertSessionHasErrors('activation');
        $this->assertSame(ProjectStatus::Draft, $emptyObjective->fresh()->status);
    }

    public function test_activating_lite_project_preserves_profile_and_hides_sprints(): void
    {
        $admin = User::factory()->admin()->create();
        $lite = Project::factory()->lite()->draft()->create([
            'key' => 'LITACT',
            'name' => 'Quick Internal Tool',
        ]);

        $this->actingAs($admin)
            ->patch(route('projects.activate', $lite))
            ->assertRedirect(route('projects.show', $lite));

        $fresh = $lite->fresh();
        $this->assertSame(ProjectStatus::Active, $fresh->status);
        $this->assertSame(ProjectProfile::Lite, $fresh->profile);
        $this->assertFalse($admin->can('viewSprints', $fresh));
        $this->assertFalse($admin->can('manageSprints', $fresh));

        $response = $this->actingAs($admin)->get(route('projects.show', $fresh));
        $response->assertOk();
        $navKeys = collect($response->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertNotContains('sprints', $navKeys);
    }

    public function test_forged_status_and_activated_at_are_ignored_on_create_and_update(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();

        $this->actingAs($admin)->post(route('projects.store'), [
            'key' => 'FRG1',
            'name' => 'Forged Status Project',
            'objective' => 'Ensure status cannot be forged on creation.',
            'manager_id' => $pm->id,
            'team_size' => 4,
            'duration_weeks' => 8,
            'criticality' => 'medium',
            'status' => 'active',
            'activated_at' => '2026-01-01 00:00:00',
        ])->assertRedirect();

        $created = Project::query()->where('key', 'FRG1')->firstOrFail();
        $this->assertSame(ProjectStatus::Draft, $created->status);
        $this->assertNull($created->activated_at);

        $this->actingAs($admin)->put(route('projects.update', $created), [
            'key' => 'FRG1',
            'name' => 'Forged Status Project',
            'objective' => 'Ensure status cannot be forged on update.',
            'manager_id' => $pm->id,
            'team_size' => 4,
            'duration_weeks' => 8,
            'criticality' => 'medium',
            'status' => 'active',
            'activated_at' => '2026-01-01 00:00:00',
        ])->assertRedirect();

        $created->refresh();
        $this->assertSame(ProjectStatus::Draft, $created->status);
        $this->assertNull($created->activated_at);
    }

    public function test_activation_rejects_draft_project_with_stale_suggested_profile_drift(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();

        // Simulate a legacy project meeting all Formal conditions whose stored suggestion stayed Standard.
        $driftedAccept = Project::factory()->create([
            'key' => 'DRFT1',
            'name' => 'Legacy Formal Project',
            'manager_id' => $pm->id,
            'created_by' => $admin->id,
            'team_size' => 5,
            'duration_weeks' => 8,
            'has_external_customer' => true,
            'requires_contract' => true,
            'criticality' => ProjectCriticality::High,
            'suggested_profile' => ProjectProfile::Standard,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => null,
            'status' => ProjectStatus::Draft,
            'activated_at' => null,
        ]);
        ProjectMember::factory()->create(['project_id' => $driftedAccept->id, 'user_id' => $dev->id]);

        $checklist = app(ProjectService::class)->activationChecklist($driftedAccept);
        $this->assertFalse($checklist['can_activate']);
        $profileCheck = collect($checklist['checks'])->firstWhere('key', 'has_valid_profile');
        $this->assertFalse($profileCheck['passed']);
        $this->assertStringContainsString('Formal', $profileCheck['message']);
        $this->assertStringContainsString('Standard', $profileCheck['message']);

        // Unauthorized role remains blocked with 403.
        $this->actingAs($dev)
            ->patch(route('projects.activate', $driftedAccept))
            ->assertForbidden();

        // Admin cannot activate while stored recommendation is stale.
        $this->actingAs($admin)
            ->from(route('projects.show', $driftedAccept))
            ->patch(route('projects.activate', $driftedAccept))
            ->assertRedirect(route('projects.show', $driftedAccept))
            ->assertSessionHasErrors('activation');

        $driftedAccept->refresh();
        $this->assertSame(ProjectStatus::Draft, $driftedAccept->status);
        $this->assertNull($driftedAccept->activated_at);

        // Overriding without a reason fails validation.
        $this->actingAs($pm)
            ->patch(route('projects.profile.update', $driftedAccept), [
                'profile' => ProjectProfile::Standard->value,
                'profile_override_reason' => '   ',
            ])
            ->assertSessionHasErrors('profile_override_reason');

        // Reconciling by accepting Formal allows activation.
        $this->actingAs($pm)
            ->patch(route('projects.profile.update', $driftedAccept), [
                'profile' => ProjectProfile::Formal->value,
            ])
            ->assertRedirect(route('projects.show', $driftedAccept));

        $driftedAccept->refresh();
        $this->assertSame(ProjectProfile::Formal, $driftedAccept->suggested_profile);
        $this->assertSame(ProjectProfile::Formal, $driftedAccept->profile);
        $this->assertNull($driftedAccept->profile_override_reason);

        $this->actingAs($pm)
            ->patch(route('projects.activate', $driftedAccept))
            ->assertRedirect(route('projects.show', $driftedAccept));
        $this->assertSame(ProjectStatus::Active, $driftedAccept->fresh()->status);

        // Reconciling a drifted draft by overriding to Standard with a valid trimmed reason also allows activation.
        $driftedOverride = Project::factory()->create([
            'key' => 'DRFT2',
            'name' => 'Legacy Overridden Project',
            'manager_id' => $pm->id,
            'created_by' => $admin->id,
            'team_size' => 5,
            'duration_weeks' => 8,
            'has_external_customer' => true,
            'requires_contract' => true,
            'criticality' => ProjectCriticality::High,
            'suggested_profile' => ProjectProfile::Standard,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => null,
            'status' => ProjectStatus::Draft,
            'activated_at' => null,
        ]);

        $this->actingAs($admin)
            ->patch(route('projects.activate', $driftedOverride))
            ->assertSessionHasErrors('activation');

        $this->actingAs($admin)
            ->patch(route('projects.profile.update', $driftedOverride), [
                'profile' => ProjectProfile::Standard->value,
                'profile_override_reason' => '  Approved phased governance waiver.  ',
            ])
            ->assertRedirect(route('projects.show', $driftedOverride));

        $driftedOverride->refresh();
        $this->assertSame(ProjectProfile::Formal, $driftedOverride->suggested_profile);
        $this->assertSame(ProjectProfile::Standard, $driftedOverride->profile);
        $this->assertSame('Approved phased governance waiver.', $driftedOverride->profile_override_reason);

        $this->actingAs($admin)
            ->patch(route('projects.activate', $driftedOverride))
            ->assertRedirect(route('projects.show', $driftedOverride));
        $this->assertSame(ProjectStatus::Active, $driftedOverride->fresh()->status);
    }
}
