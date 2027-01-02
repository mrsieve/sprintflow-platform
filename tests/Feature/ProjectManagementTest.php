<?php

namespace Tests\Feature;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_management_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_guests_are_redirected_to_login_for_all_project_routes(): void
    {
        $project = Project::factory()->create();

        $this->get(route('projects.index'))->assertRedirect(route('login'));
        $this->get(route('projects.create'))->assertRedirect(route('login'));
        $this->post(route('projects.store'), [])->assertRedirect(route('login'));
        $this->get(route('projects.show', $project))->assertRedirect(route('login'));
        $this->get(route('projects.edit', $project))->assertRedirect(route('login'));
        $this->put(route('projects.update', $project), [])->assertRedirect(route('login'));
        $this->delete(route('projects.destroy', $project))->assertRedirect(route('login'));
    }

    public function test_inactive_user_is_logged_out_and_redirected_from_projects(): void
    {
        $user = User::factory()->inactive()->admin()->create();

        $this->actingAs($user)
            ->get(route('projects.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_projects_sidebar_link_is_enabled_and_active_without_soon_label(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->create(['manager_id' => $pm->id, 'created_by' => $pm->id]);

        $indexResponse = $this->actingAs($pm)->get(route('projects.index'));
        $indexResponse->assertOk();

        $indexItems = collect($indexResponse->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => $group['items']);
        $projectsItem = $indexItems->firstWhere('key', 'projects');

        $this->assertTrue($projectsItem['enabled']);
        $this->assertTrue($projectsItem['active']);
        $this->assertSame(route('projects.index'), $projectsItem['url']);
        $indexResponse->assertSee('aria-current="page"', false);
        $indexResponse->assertSee(route('projects.index'), false);

        // Unfinished modules remain disabled with Soon labels.
        $this->assertSame(5, $indexItems->where('enabled', false)->count());
        $indexResponse->assertSee('aria-disabled="true"', false);
        $indexResponse->assertSee('Soon');

        $showResponse = $this->actingAs($pm)->get(route('projects.show', $project));
        $showResponse->assertOk();
        $showItems = collect($showResponse->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => $group['items']);
        $this->assertTrue($showItems->firstWhere('key', 'projects')['active']);
    }

    public function test_project_listing_scoping_respects_all_five_roles(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $managed = Project::factory()->create([
            'key' => 'MGD',
            'name' => 'Managed Alpha',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);

        $createdByPmReassigned = Project::factory()->create([
            'key' => 'CRTD',
            'name' => 'Created By PM',
            'manager_id' => $otherPm->id,
            'created_by' => $pm->id,
        ]);

        $other = Project::factory()->create([
            'key' => 'OTH',
            'name' => 'Other Secret Project',
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);

        ProjectMember::factory()->create(['project_id' => $managed->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $managed->id, 'user_id' => $qa->id]);
        ProjectMember::factory()->create(['project_id' => $other->id, 'user_id' => $qa->id]);

        // Admin sees all 3.
        $this->actingAs($admin)->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Managed Alpha')
            ->assertSee('Created By PM')
            ->assertSee('Other Secret Project');

        // PM sees managed and created, not unrelated.
        $this->actingAs($pm)->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Managed Alpha')
            ->assertSee('Created By PM')
            ->assertDontSee('Other Secret Project');

        // PO sees only owned project.
        $this->actingAs($po)->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Managed Alpha')
            ->assertDontSee('Created By PM')
            ->assertDontSee('Other Secret Project');

        // Dev sees only assigned project.
        $this->actingAs($dev)->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Managed Alpha')
            ->assertDontSee('Created By PM')
            ->assertDontSee('Other Secret Project');

        // QA sees both assigned projects.
        $this->actingAs($qa)->get(route('projects.index'))
            ->assertOk()
            ->assertSee('Managed Alpha')
            ->assertSee('Other Secret Project')
            ->assertDontSee('Created By PM');
    }

    public function test_search_filtering_sorting_and_pagination_preserve_scoping_and_query(): void
    {
        $dev = User::factory()->developer()->create();

        $matching = Project::factory()->formal()->active()->create([
            'key' => 'PAY',
            'name' => 'Payment Gateway',
            'objective' => 'Deliver secure checkout billing',
            'criticality' => ProjectCriticality::High,
            'duration_weeks' => 16,
        ]);
        ProjectMember::factory()->create(['project_id' => $matching->id, 'user_id' => $dev->id]);

        $nonMatching = Project::factory()->lite()->draft()->create([
            'key' => 'DOC',
            'name' => 'Docs Site',
            'objective' => 'Internal handbook updates',
            'criticality' => ProjectCriticality::Low,
            'duration_weeks' => 2,
        ]);
        ProjectMember::factory()->create(['project_id' => $nonMatching->id, 'user_id' => $dev->id]);

        // Unauthorized project matching search term must never leak.
        Project::factory()->formal()->active()->create([
            'key' => 'PAYX',
            'name' => 'Secret Payment Vault',
            'objective' => 'Confidential payment system',
            'criticality' => ProjectCriticality::High,
        ]);

        // Search by objective, case-insensitive.
        // Note: accessible projects still appear in the header project selector, so assert the filtered table dataset.
        $billingResponse = $this->actingAs($dev)->get(route('projects.index', ['search' => 'BILLING']));
        $billingResponse->assertOk()
            ->assertSee('Payment Gateway')
            ->assertDontSee('Secret Payment Vault');
        $this->assertSame(['Payment Gateway'], $billingResponse->viewData('projects')->pluck('name')->all());

        // LIKE wildcard characters are escaped safely.
        $wildcardResponse = $this->actingAs($dev)->get(route('projects.index', ['search' => '%_']));
        $wildcardResponse->assertOk()
            ->assertSee('No matching projects')
            ->assertDontSee('Secret Payment Vault');
        $this->assertSame([], $wildcardResponse->viewData('projects')->pluck('name')->all());

        // Combined status + profile + criticality filters.
        $filteredResponse = $this->actingAs($dev)->get(route('projects.index', [
            'status' => ProjectStatus::Active->value,
            'profile' => ProjectProfile::Formal->value,
            'criticality' => ProjectCriticality::High->value,
        ]));
        $filteredResponse->assertOk()
            ->assertSee('Payment Gateway')
            ->assertDontSee('Secret Payment Vault');
        $this->assertSame(['Payment Gateway'], $filteredResponse->viewData('projects')->pluck('name')->all());

        // Invalid filter values are ignored safely without error.
        $invalidFilterResponse = $this->actingAs($dev)->get(route('projects.index', [
            'status' => 'invalid',
            'profile' => 'unknown',
            'criticality' => 'extreme',
            'sort' => 'drop_table',
        ]));
        $invalidFilterResponse->assertOk()
            ->assertSee('Payment Gateway')
            ->assertSee('Docs Site')
            ->assertDontSee('Secret Payment Vault');
        $this->assertCount(2, $invalidFilterResponse->viewData('projects'));

        // Pagination preserves query parameters (12 per page).
        $admin = User::factory()->admin()->create();
        Project::factory()->standard()->active()->count(15)->create(['name' => 'Bulk Alpha']);

        $pageTwo = $this->actingAs($admin)->get(route('projects.index', [
            'search' => 'Bulk',
            'sort' => 'key_asc',
            'page' => 2,
        ]));
        $pageTwo->assertOk();
        $this->assertSame(15, $pageTwo->viewData('projects')->total());
        $this->assertSame(3, $pageTwo->viewData('projects')->count());
        $this->assertStringContainsString('search=Bulk', $pageTwo->viewData('projects')->url(1));
        $this->assertStringContainsString('sort=key_asc', $pageTwo->viewData('projects')->url(1));
    }

    public function test_empty_state_differs_between_no_projects_and_unprivileged_user(): void
    {
        $admin = User::factory()->admin()->create();
        $dev = User::factory()->developer()->create();

        $this->actingAs($admin)->get(route('projects.index'))
            ->assertOk()
            ->assertSee('No projects yet')
            ->assertSee('Create your first project');

        $this->actingAs($dev)->get(route('projects.index'))
            ->assertOk()
            ->assertSee('No projects yet')
            ->assertSee('You are not assigned to any projects yet.')
            ->assertDontSee('New Project');
    }

    public function test_admin_can_create_project_with_active_pm_and_po_and_defaults(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();

        $response = $this->actingAs($admin)->post(route('projects.store'), [
            'key' => '  web-1  ',
            'name' => '  Customer Portal  ',
            'objective' => 'Launch self-service portal for customers.',
            'description' => 'Initial phase scope notes.',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'team_size' => 5,
            'duration_weeks' => 10,
            'start_date' => '2027-01-04',
            'end_date' => '2027-03-19',
            'has_external_customer' => '1',
            'requires_contract' => '1',
            'criticality' => ProjectCriticality::High->value,
            // Forged guarded fields must be ignored; recommendation is server-computed.
            'status' => ProjectStatus::Active->value,
            'activated_at' => '2026-12-01 00:00:00',
            'created_by' => $pm->id,
            'next_item_number' => 99,
            'override_profile' => '0',
            'suggested_profile' => ProjectProfile::Lite->value,
            'profile' => ProjectProfile::Lite->value,
            'profile_override_reason' => 'Bypass attempt',
        ]);

        $project = Project::query()->where('key', 'WEB-1')->firstOrFail();

        $response->assertRedirect(route('projects.show', $project));
        $response->assertSessionHas('success');

        $this->assertSame('WEB-1', $project->key);
        $this->assertSame('Customer Portal', $project->name);
        $this->assertSame('Launch self-service portal for customers.', $project->objective);
        $this->assertSame('Initial phase scope notes.', $project->description);
        $this->assertSame($pm->id, $project->manager_id);
        $this->assertSame($po->id, $project->product_owner_id);
        $this->assertSame($admin->id, $project->created_by);
        $this->assertSame(5, $project->team_size);
        $this->assertSame(10, $project->duration_weeks);
        $this->assertSame('2027-01-04', $project->start_date?->format('Y-m-d'));
        $this->assertSame('2027-03-19', $project->end_date?->format('Y-m-d'));
        $this->assertTrue($project->has_external_customer);
        $this->assertTrue($project->requires_contract);
        $this->assertSame(ProjectCriticality::High, $project->criticality);
        $this->assertSame(ProjectProfile::Formal, $project->suggested_profile);
        $this->assertSame(ProjectProfile::Formal, $project->profile);
        $this->assertNull($project->profile_override_reason);
        $this->assertSame(ProjectStatus::Draft, $project->status);
        $this->assertNull($project->activated_at);
        $this->assertSame(1, $project->next_item_number);
    }

    public function test_project_manager_create_always_assigns_self_as_manager(): void
    {
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();

        $response = $this->actingAs($pm)->post(route('projects.store'), [
            'key' => 'mob',
            'name' => 'Mobile App',
            'objective' => 'Deliver iOS and Android client.',
            'manager_id' => $otherPm->id,
            'team_size' => 3,
            'duration_weeks' => 4,
            'criticality' => ProjectCriticality::Low->value,
        ]);

        $project = Project::query()->where('key', 'MOB')->firstOrFail();
        $response->assertRedirect(route('projects.show', $project));

        $this->assertSame($pm->id, $project->manager_id);
        $this->assertSame($pm->id, $project->created_by);
        $this->assertSame(ProjectStatus::Draft, $project->status);
        $this->assertSame(ProjectProfile::Lite, $project->suggested_profile);
        $this->assertSame(ProjectProfile::Lite, $project->profile);
        $this->assertNull($project->profile_override_reason);
    }

    public function test_po_developer_and_qa_cannot_create_projects(): void
    {
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        foreach ([$po, $dev, $qa] as $user) {
            $this->actingAs($user)->get(route('projects.create'))->assertForbidden();
            $this->actingAs($user)->post(route('projects.store'), [
                'key' => 'DENY',
                'name' => 'Unauthorized',
                'objective' => 'Should fail.',
                'team_size' => 2,
                'duration_weeks' => 4,
                'criticality' => ProjectCriticality::Low->value,
            ])->assertForbidden();
        }

        $this->assertDatabaseCount('projects', 0);
    }

    public function test_project_validation_enforces_constraints_and_role_eligibility(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();
        $inactivePm = User::factory()->inactive()->projectManager()->create();
        $activePm = User::factory()->projectManager()->create();
        $inactivePo = User::factory()->inactive()->productOwner()->create();
        $dev = User::factory()->developer()->create();

        Project::factory()->create(['key' => 'DUP']);

        // Missing required fields.
        $this->actingAs($admin)->post(route('projects.store'), [])
            ->assertSessionHasErrors([
                'key',
                'name',
                'objective',
                'manager_id',
                'team_size',
                'duration_weeks',
                'criticality',
            ]);

        // Duplicate key (case-insensitive via normalization), bad format, invalid dates/numbers.
        $this->actingAs($admin)->post(route('projects.store'), [
            'key' => 'dup',
            'name' => 'Duplicate Key',
            'objective' => 'Objective text',
            'manager_id' => $activePm->id,
            'team_size' => 0,
            'duration_weeks' => 0,
            'start_date' => '2027-03-10',
            'end_date' => '2027-03-01',
            'criticality' => 'invalid',
        ])->assertSessionHasErrors([
            'key',
            'team_size',
            'duration_weeks',
            'end_date',
            'criticality',
        ]);

        // End date without start date.
        $this->actingAs($admin)->post(route('projects.store'), [
            'key' => 'DATE1',
            'name' => 'Date Check',
            'objective' => 'Objective text',
            'manager_id' => $activePm->id,
            'team_size' => 2,
            'duration_weeks' => 4,
            'end_date' => '2027-03-01',
            'criticality' => ProjectCriticality::Medium->value,
        ])->assertSessionHasErrors(['start_date']);

        // Invalid key formats.
        foreach (['A', '1ABC', 'BAD KEY', 'WEB/1'] as $badKey) {
            $this->actingAs($admin)->post(route('projects.store'), [
                'key' => $badKey,
                'name' => 'Bad Key',
                'objective' => 'Objective text',
                'manager_id' => $activePm->id,
                'team_size' => 2,
                'duration_weeks' => 4,
                'criticality' => ProjectCriticality::Medium->value,
            ])->assertSessionHasErrors(['key']);
        }

        // Admin cannot assign Admin, inactive PM, or Developer as manager; cannot assign inactive PO or Dev as PO.
        foreach ([$otherAdmin->id, $inactivePm->id, $dev->id] as $invalidManagerId) {
            $this->actingAs($admin)->post(route('projects.store'), [
                'key' => 'MGR'.$invalidManagerId,
                'name' => 'Bad Manager',
                'objective' => 'Objective text',
                'manager_id' => $invalidManagerId,
                'team_size' => 2,
                'duration_weeks' => 4,
                'criticality' => ProjectCriticality::Medium->value,
            ])->assertSessionHasErrors(['manager_id']);
        }

        foreach ([$inactivePo->id, $dev->id] as $invalidPoId) {
            $this->actingAs($admin)->post(route('projects.store'), [
                'key' => 'PO'.$invalidPoId,
                'name' => 'Bad PO',
                'objective' => 'Objective text',
                'manager_id' => $activePm->id,
                'product_owner_id' => $invalidPoId,
                'team_size' => 2,
                'duration_weeks' => 4,
                'criticality' => ProjectCriticality::Medium->value,
            ])->assertSessionHasErrors(['product_owner_id']);
        }

        // Date span does not need to match duration_weeks exactly.
        $this->actingAs($admin)->post(route('projects.store'), [
            'key' => 'FLEX',
            'name' => 'Flexible Schedule',
            'objective' => 'Objective text',
            'manager_id' => $activePm->id,
            'team_size' => 3,
            'duration_weeks' => 8,
            'start_date' => '2027-01-01',
            'end_date' => '2027-02-28',
            'criticality' => ProjectCriticality::Medium->value,
        ])->assertRedirect();

        $this->assertDatabaseHas('projects', ['key' => 'FLEX', 'duration_weeks' => 8]);
    }

    public function test_show_page_enforces_visibility_lite_sprint_hiding_and_clean_ui(): void
    {
        $admin = User::factory()->admin()->create();
        $dev = User::factory()->developer()->create();

        $lite = Project::factory()->lite()->active()->create([
            'key' => 'PORT',
            'name' => 'Portfolio Site',
            'objective' => 'Publish personal showcase.',
        ]);
        $standard = Project::factory()->standard()->active()->create([
            'key' => 'ERP',
            'name' => 'Internal ERP',
        ]);

        // Unassigned developer gets 403.
        $this->actingAs($dev)->get(route('projects.show', $lite))->assertForbidden();

        // Lite project hides Sprints in sidebar.
        $liteResponse = $this->actingAs($admin)->get(route('projects.show', $lite));
        $liteResponse->assertOk()
            ->assertSee('Portfolio Site')
            ->assertSee('Publish personal showcase.')
            ->assertDontSee('SF-')
            ->assertDontSee('github.com')
            ->assertDontSee('AI-LOG')
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2013}");

        $liteNavKeys = collect($liteResponse->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertNotContains('sprints', $liteNavKeys);

        // Standard project shows Sprints in sidebar.
        $standardResponse = $this->actingAs($admin)->get(route('projects.show', $standard));
        $standardResponse->assertOk();
        $standardNavKeys = collect($standardResponse->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertContains('sprints', $standardNavKeys);
    }

    public function test_editing_preserves_profile_status_and_blocks_pm_manager_reassignment(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $activatedAt = now()->subDays(3)->startOfSecond();
        $project = Project::factory()->formal()->active()->create([
            'key' => 'CRM',
            'name' => 'CRM Upgrade',
            'manager_id' => $pm->id,
            'product_owner_id' => null,
            'created_by' => $pm->id,
            'activated_at' => $activatedAt,
            'profile_override_reason' => 'Executive mandate',
            'next_item_number' => 7,
        ]);

        Project::factory()->create(['key' => 'TAKEN']);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $qa->id]);

        // Unauthorized editors receive 403.
        foreach ([$otherPm, $po, $dev, $qa] as $user) {
            $this->actingAs($user)->get(route('projects.edit', $project))->assertForbidden();
            $this->actingAs($user)->put(route('projects.update', $project), [
                'key' => 'CRM',
                'name' => 'Hacked',
                'objective' => 'Should fail',
                'team_size' => 2,
                'duration_weeks' => 4,
                'criticality' => ProjectCriticality::Low->value,
            ])->assertForbidden();
        }

        // Managing PM cannot change key to another existing project's key.
        $this->actingAs($pm)->put(route('projects.update', $project), [
            'key' => 'taken',
            'name' => 'CRM Upgrade v2',
            'objective' => 'Updated objective',
            'team_size' => 6,
            'duration_weeks' => 12,
            'criticality' => ProjectCriticality::High->value,
        ])->assertSessionHasErrors(['key']);

        // Managing PM can edit project with same key; omitting profile preserves existing profile
        // while suggested_profile recalculates server-side and status/manager stay protected.
        $this->actingAs($pm)->put(route('projects.update', $project), [
            'key' => 'crm',
            'name' => 'CRM Upgrade v2',
            'objective' => 'Updated objective text.',
            'description' => 'Updated scope notes.',
            'manager_id' => $otherPm->id,
            'product_owner_id' => $po->id,
            'team_size' => 6,
            'duration_weeks' => 14,
            'has_external_customer' => '0',
            'requires_contract' => '0',
            'criticality' => ProjectCriticality::Medium->value,
            'status' => ProjectStatus::Draft->value,
            'suggested_profile' => ProjectProfile::Lite->value,
            'next_item_number' => 1,
        ])->assertRedirect(route('projects.show', $project));

        $project->refresh();
        $this->assertSame('CRM', $project->key);
        $this->assertSame('CRM Upgrade v2', $project->name);
        $this->assertSame($pm->id, $project->manager_id);
        $this->assertSame($po->id, $project->product_owner_id);
        $this->assertSame(6, $project->team_size);
        $this->assertSame(14, $project->duration_weeks);
        $this->assertFalse($project->has_external_customer);
        $this->assertFalse($project->requires_contract);
        $this->assertSame(ProjectCriticality::Medium, $project->criticality);
        $this->assertSame(ProjectStatus::Active, $project->status);
        $this->assertSame($activatedAt->toDateTimeString(), $project->activated_at?->toDateTimeString());
        $this->assertSame(ProjectProfile::Formal, $project->profile);
        $this->assertSame(ProjectProfile::Standard, $project->suggested_profile);
        $this->assertSame('Executive mandate', $project->profile_override_reason);
        $this->assertSame(7, $project->next_item_number);

        // Admin can rename key and reassign manager to another active PM while preserving omitted profile.
        $this->actingAs($admin)->put(route('projects.update', $project), [
            'key' => 'CRM2',
            'name' => 'CRM Platform',
            'objective' => 'Admin updated objective.',
            'manager_id' => $otherPm->id,
            'product_owner_id' => '',
            'team_size' => 8,
            'duration_weeks' => 16,
            'criticality' => ProjectCriticality::High->value,
        ])->assertRedirect(route('projects.show', $project));

        $project->refresh();
        $this->assertSame('CRM2', $project->key);
        $this->assertSame($otherPm->id, $project->manager_id);
        $this->assertNull($project->product_owner_id);
        $this->assertSame(ProjectProfile::Formal, $project->profile);
        $this->assertSame(ProjectProfile::Formal, $project->suggested_profile);
        $this->assertNull($project->profile_override_reason);
        $this->assertSame(ProjectStatus::Active, $project->status);
    }

    public function test_only_admin_can_delete_project_and_memberships_cascade(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $project = Project::factory()->draft()->create([
            'key' => 'DEL1',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $qa->id]);

        foreach ([$pm, $po, $dev, $qa] as $user) {
            $this->actingAs($user)->delete(route('projects.destroy', $project))->assertForbidden();
        }

        $this->assertDatabaseHas('projects', ['id' => $project->id]);
        $this->assertDatabaseCount('project_members', 2);

        $this->actingAs($admin)
            ->delete(route('projects.destroy', $project))
            ->assertRedirect(route('projects.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $this->assertDatabaseCount('project_members', 0);
    }

    public function test_dashboard_statistics_update_after_project_create_edit_and_delete(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();

        $initial = $this->actingAs($admin)->get(route('dashboard'));
        $initial->assertOk();
        $this->assertSame(0, $initial->viewData('stats')['total_projects']);
        $this->assertSame(0, $initial->viewData('stats')['draft_projects']);

        // Create via SF-107 endpoint.
        $this->actingAs($admin)->post(route('projects.store'), [
            'key' => 'STAT',
            'name' => 'Analytics Initiative',
            'objective' => 'Track real project metrics.',
            'manager_id' => $pm->id,
            'team_size' => 4,
            'duration_weeks' => 8,
            'criticality' => ProjectCriticality::Medium->value,
        ])->assertRedirect();

        $project = Project::query()->where('key', 'STAT')->firstOrFail();

        $afterCreate = $this->actingAs($admin)->get(route('dashboard'));
        $afterCreate->assertOk()->assertSee('Analytics Initiative');
        $this->assertSame(1, $afterCreate->viewData('stats')['total_projects']);
        $this->assertSame(1, $afterCreate->viewData('stats')['draft_projects']);
        $this->assertSame(0, $afterCreate->viewData('stats')['active_projects']);

        // Edit via SF-107 endpoint.
        $this->actingAs($admin)->put(route('projects.update', $project), [
            'key' => 'STAT2',
            'name' => 'Analytics Platform',
            'objective' => 'Track updated metrics.',
            'manager_id' => $pm->id,
            'team_size' => 6,
            'duration_weeks' => 12,
            'criticality' => ProjectCriticality::High->value,
        ])->assertRedirect();

        $afterEdit = $this->actingAs($admin)->get(route('dashboard'));
        $afterEdit->assertOk()->assertSee('Analytics Platform')->assertSee('STAT2');
        $this->assertSame(1, $afterEdit->viewData('stats')['total_projects']);

        // Delete via SF-107 endpoint.
        $this->actingAs($admin)->delete(route('projects.destroy', $project))->assertRedirect();

        $afterDelete = $this->actingAs($admin)->get(route('dashboard'));
        $afterDelete->assertOk()->assertDontSee('Analytics Platform');
        $this->assertSame(0, $afterDelete->viewData('stats')['total_projects']);
        $this->assertSame(0, $afterDelete->viewData('stats')['draft_projects']);
    }

    public function test_literal_search_escapes_percent_underscore_and_escape_character(): void
    {
        $dev = User::factory()->developer()->create();

        $percentProject = Project::factory()->standard()->active()->create([
            'key' => 'PCT',
            'name' => '100% Migration',
            'objective' => 'Complete cutover',
        ]);
        $underscoreProject = Project::factory()->standard()->active()->create([
            'key' => 'USC',
            'name' => 'API_V2 Rollout',
            'objective' => 'Launch updated endpoints',
        ]);
        $bangProject = Project::factory()->standard()->active()->create([
            'key' => 'BNG',
            'name' => 'Alert! Ready',
            'objective' => 'Escaped symbol test',
        ]);
        $plainProject = Project::factory()->standard()->active()->create([
            'key' => 'PLN',
            'name' => 'Plain Workspace',
            'objective' => 'No special characters here',
        ]);
        $unauthorizedPercent = Project::factory()->standard()->active()->create([
            'key' => 'SEC',
            'name' => 'Secret 100% Vault',
            'objective' => 'Unauthorized',
        ]);

        foreach ([$percentProject, $underscoreProject, $bangProject, $plainProject] as $assigned) {
            ProjectMember::factory()->create(['project_id' => $assigned->id, 'user_id' => $dev->id]);
        }

        // Literal % must only match 100% Migration and never leak unauthorized projects.
        $percentResponse = $this->actingAs($dev)->get(route('projects.index', ['search' => '%']));
        $percentResponse->assertOk()->assertDontSee($unauthorizedPercent->name);
        $this->assertSame(['100% Migration'], $percentResponse->viewData('projects')->pluck('name')->all());

        // Literal _ must only match API_V2 Rollout.
        $underscoreResponse = $this->actingAs($dev)->get(route('projects.index', ['search' => '_']));
        $underscoreResponse->assertOk()->assertDontSee($unauthorizedPercent->name);
        $this->assertSame(['API_V2 Rollout'], $underscoreResponse->viewData('projects')->pluck('name')->all());

        // Literal escape character ! must only match Alert! Ready.
        $bangResponse = $this->actingAs($dev)->get(route('projects.index', ['search' => '!']));
        $bangResponse->assertOk()->assertDontSee($unauthorizedPercent->name);
        $this->assertSame(['Alert! Ready'], $bangResponse->viewData('projects')->pluck('name')->all());

        // Combined !% must match nothing.
        $combinedResponse = $this->actingAs($dev)->get(route('projects.index', ['search' => '!%']));
        $combinedResponse->assertOk()->assertSee('No matching projects');
        $this->assertSame([], $combinedResponse->viewData('projects')->pluck('name')->all());
    }

    public function test_update_validation_rejects_inactive_or_wrong_role_manager_and_product_owner(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $inactivePm = User::factory()->projectManager()->inactive()->create();
        $dev = User::factory()->developer()->create();
        $inactivePo = User::factory()->productOwner()->inactive()->create();

        $project = Project::factory()->standard()->create([
            'key' => 'UPDV',
            'manager_id' => $pm->id,
            'created_by' => $admin->id,
        ]);

        // Inactive manager rejected.
        $this->actingAs($admin)->put(route('projects.update', $project), [
            'key' => 'UPDV',
            'name' => $project->name,
            'objective' => $project->objective,
            'manager_id' => $inactivePm->id,
            'team_size' => 4,
            'duration_weeks' => 8,
            'criticality' => ProjectCriticality::Medium->value,
        ])->assertSessionHasErrors(['manager_id']);

        // Wrong-role manager and inactive PO rejected.
        $this->actingAs($admin)->put(route('projects.update', $project), [
            'key' => 'UPDV',
            'name' => $project->name,
            'objective' => $project->objective,
            'manager_id' => $dev->id,
            'product_owner_id' => $inactivePo->id,
            'team_size' => 4,
            'duration_weeks' => 8,
            'criticality' => ProjectCriticality::Medium->value,
        ])->assertSessionHasErrors(['manager_id', 'product_owner_id']);

        $project->refresh();
        $this->assertSame($pm->id, $project->manager_id);
        $this->assertNull($project->product_owner_id);
    }

    public function test_projects_index_renders_responsive_mobile_cards_and_desktop_table(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create(['name' => 'Daniel Wilson']);
        $dev = User::factory()->developer()->create();

        $drifted = Project::factory()->create([
            'key' => 'DRFT',
            'name' => 'Drifted Formal Initiative',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
            'status' => ProjectStatus::Active,
            'criticality' => ProjectCriticality::High,
            'team_size' => 6,
            'duration_weeks' => 1,
            'has_external_customer' => true,
            'requires_contract' => false,
            'suggested_profile' => ProjectProfile::Standard,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => null,
        ]);

        $overridden = Project::factory()->formal()->create([
            'key' => 'OVRD',
            'name' => 'Overridden Standard Portal',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
            'status' => ProjectStatus::Draft,
            'criticality' => ProjectCriticality::Medium,
            'team_size' => 4,
            'duration_weeks' => 8,
            'suggested_profile' => ProjectProfile::Formal,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => 'Approved waiver.',
        ]);

        ProjectMember::factory()->create(['project_id' => $drifted->id, 'user_id' => $dev->id, 'added_by' => $pm->id]);
        ProjectMember::factory()->create(['project_id' => $overridden->id, 'user_id' => $dev->id, 'added_by' => $pm->id]);

        $extractMobileSection = function (string $html): string {
            $start = strpos($html, 'data-projects-mobile');
            $end = strpos($html, 'data-projects-desktop');
            $this->assertNotFalse($start);
            $this->assertNotFalse($end);

            return substr($html, $start, $end - $start);
        };

        // Admin sees both mobile cards and desktop table, all fields, links, and View/Edit/Delete 44x44px buttons.
        $adminResponse = $this->actingAs($admin)->get(route('projects.index'));
        $adminResponse->assertOk()
            ->assertSee('divide-y divide-border lg:hidden', false)
            ->assertSee('hidden overflow-x-auto lg:block', false)
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2013}");

        $adminMobile = $extractMobileSection($adminResponse->getContent());
        $this->assertStringContainsString('Drifted Formal Initiative', $adminMobile);
        $this->assertStringContainsString('Overridden Standard Portal', $adminMobile);
        $this->assertStringContainsString('DRFT', $adminMobile);
        $this->assertStringContainsString('OVRD', $adminMobile);
        $this->assertStringContainsString('Manager: Daniel Wilson', $adminMobile);
        $this->assertStringContainsString('Recommended: Formal', $adminMobile);
        $this->assertStringContainsString('Suggested: Formal', $adminMobile);
        $this->assertStringContainsString('Active', $adminMobile);
        $this->assertStringContainsString('Draft', $adminMobile);
        $this->assertStringContainsString('High', $adminMobile);
        $this->assertStringContainsString('Medium', $adminMobile);
        $this->assertStringContainsString('1 wk', $adminMobile);
        $this->assertStringContainsString('8 wks', $adminMobile);
        $this->assertStringContainsString(route('projects.show', $drifted), $adminMobile);
        $this->assertStringContainsString(route('projects.edit', $drifted), $adminMobile);
        $this->assertStringContainsString(route('members.index', ['project' => $drifted->key]), $adminMobile);
        $this->assertStringContainsString('prepare-delete-project', $adminMobile);
        $this->assertStringContainsString('open-modal', $adminMobile);
        $this->assertStringContainsString('h-11 w-11', $adminMobile);
        $this->assertStringContainsString('title="View project"', $adminMobile);
        $this->assertStringContainsString('aria-label="View Drifted Formal Initiative"', $adminMobile);
        $this->assertStringContainsString('title="Edit project"', $adminMobile);
        $this->assertStringContainsString('aria-label="Edit Drifted Formal Initiative"', $adminMobile);
        $this->assertStringContainsString('title="Delete project"', $adminMobile);
        $this->assertStringContainsString('aria-label="Delete Drifted Formal Initiative"', $adminMobile);

        // Managing PM sees View and Edit on mobile cards, but never Delete.
        $pmResponse = $this->actingAs($pm)->get(route('projects.index'));
        $pmResponse->assertOk();
        $pmMobile = $extractMobileSection($pmResponse->getContent());
        $this->assertStringContainsString(route('projects.show', $drifted), $pmMobile);
        $this->assertStringContainsString(route('projects.edit', $drifted), $pmMobile);
        $this->assertStringNotContainsString('prepare-delete-project', $pmMobile);
        $this->assertStringNotContainsString('title="Delete project"', $pmMobile);

        // Assigned Developer sees View only on mobile cards, without Edit or Delete.
        $devResponse = $this->actingAs($dev)->get(route('projects.index'));
        $devResponse->assertOk();
        $devMobile = $extractMobileSection($devResponse->getContent());
        $this->assertStringContainsString(route('projects.show', $drifted), $devMobile);
        $this->assertStringNotContainsString(route('projects.edit', $drifted), $devMobile);
        $this->assertStringNotContainsString('title="Edit project"', $devMobile);
        $this->assertStringNotContainsString('prepare-delete-project', $devMobile);
        $this->assertStringNotContainsString('title="Delete project"', $devMobile);
    }
}
