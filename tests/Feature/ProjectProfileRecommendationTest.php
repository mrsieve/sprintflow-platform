<?php

namespace Tests\Feature;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectProfileRecommendationTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_recommendation_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_create_stores_server_computed_recommendations_and_ignores_forged_suggestion(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();

        $cases = [
            [
                'key' => 'FORMAL1',
                'team_size' => 2,
                'duration_weeks' => 3,
                'has_external_customer' => '1',
                'requires_contract' => '0',
                'criticality' => ProjectCriticality::Low->value,
                'suggested_profile' => ProjectProfile::Lite->value,
                'expected' => ProjectProfile::Formal,
            ],
            [
                'key' => 'LITE1',
                'team_size' => 3,
                'duration_weeks' => 6,
                'has_external_customer' => '0',
                'requires_contract' => '0',
                'criticality' => ProjectCriticality::Medium->value,
                'suggested_profile' => ProjectProfile::Formal->value,
                'expected' => ProjectProfile::Lite,
            ],
            [
                'key' => 'STD1',
                'team_size' => 4,
                'duration_weeks' => 6,
                'has_external_customer' => '0',
                'requires_contract' => '0',
                'criticality' => ProjectCriticality::Low->value,
                'suggested_profile' => ProjectProfile::Lite->value,
                'expected' => ProjectProfile::Standard,
            ],
            [
                'key' => 'STD2',
                'team_size' => 3,
                'duration_weeks' => 7,
                'has_external_customer' => '0',
                'requires_contract' => '0',
                'criticality' => ProjectCriticality::Medium->value,
                'suggested_profile' => ProjectProfile::Formal->value,
                'expected' => ProjectProfile::Standard,
            ],
        ];

        foreach ($cases as $case) {
            $response = $this->actingAs($admin)->post(route('projects.store'), [
                'key' => $case['key'],
                'name' => 'Project '.$case['key'],
                'objective' => 'Verify server-computed profile recommendation.',
                'manager_id' => $pm->id,
                'team_size' => $case['team_size'],
                'duration_weeks' => $case['duration_weeks'],
                'has_external_customer' => $case['has_external_customer'],
                'requires_contract' => $case['requires_contract'],
                'criticality' => $case['criticality'],
                'suggested_profile' => $case['suggested_profile'],
                'override_profile' => '0',
            ]);

            $project = Project::query()->where('key', $case['key'])->firstOrFail();
            $response->assertRedirect(route('projects.show', $project));

            $this->assertSame($case['expected'], $project->suggested_profile);
            $this->assertSame($case['expected'], $project->profile);
            $this->assertNull($project->profile_override_reason);
        }
    }

    public function test_create_supports_authorized_override_and_requires_trimmed_reason(): void
    {
        $pm = User::factory()->projectManager()->create();

        // Missing reason fails validation.
        $this->actingAs($pm)->post(route('projects.store'), [
            'key' => 'OVR1',
            'name' => 'Override Missing Reason',
            'objective' => 'Should fail without reason.',
            'team_size' => 2,
            'duration_weeks' => 4,
            'has_external_customer' => '1',
            'requires_contract' => '0',
            'criticality' => ProjectCriticality::Low->value,
            'override_profile' => '1',
            'profile' => ProjectProfile::Standard->value,
            'profile_override_reason' => '',
        ])->assertSessionHasErrors(['profile_override_reason']);

        // Whitespace-only reason fails validation.
        $this->actingAs($pm)->post(route('projects.store'), [
            'key' => 'OVR2',
            'name' => 'Override Blank Reason',
            'objective' => 'Should fail with spaces only.',
            'team_size' => 2,
            'duration_weeks' => 4,
            'has_external_customer' => '1',
            'requires_contract' => '0',
            'criticality' => ProjectCriticality::Low->value,
            'override_profile' => '1',
            'profile' => ProjectProfile::Standard->value,
            'profile_override_reason' => "   \t\n  ",
        ])->assertSessionHasErrors(['profile_override_reason']);

        $this->assertDatabaseCount('projects', 0);

        // Valid trimmed reason succeeds and stores both suggested and selected profiles.
        $response = $this->actingAs($pm)->post(route('projects.store'), [
            'key' => 'OVR3',
            'name' => 'Override Approved',
            'objective' => 'Small external pilot with waived governance.',
            'team_size' => 2,
            'duration_weeks' => 4,
            'has_external_customer' => '1',
            'requires_contract' => '0',
            'criticality' => ProjectCriticality::Low->value,
            'suggested_profile' => ProjectProfile::Lite->value,
            'override_profile' => '1',
            'profile' => ProjectProfile::Standard->value,
            'profile_override_reason' => '  Pilot phase approved by sponsor.  ',
        ]);

        $project = Project::query()->where('key', 'OVR3')->firstOrFail();
        $response->assertRedirect(route('projects.show', $project));

        $this->assertSame(ProjectProfile::Formal, $project->suggested_profile);
        $this->assertSame(ProjectProfile::Standard, $project->profile);
        $this->assertSame('Pilot phase approved by sponsor.', $project->profile_override_reason);
    }

    public function test_edit_recalculates_recommendation_on_accept_and_override(): void
    {
        $pm = User::factory()->projectManager()->create();

        $project = Project::factory()->lite()->create([
            'key' => 'CALC',
            'name' => 'Dynamic Project',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
            'team_size' => 3,
            'duration_weeks' => 6,
            'has_external_customer' => false,
            'requires_contract' => false,
            'criticality' => ProjectCriticality::Low,
            'suggested_profile' => ProjectProfile::Lite,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => 'Initial override reason',
        ]);

        // Change input to trigger Formal and accept recommendation -> clears reason.
        $this->actingAs($pm)->put(route('projects.update', $project), [
            'key' => 'CALC',
            'name' => 'Dynamic Project',
            'objective' => 'Now requires formal contract.',
            'team_size' => 3,
            'duration_weeks' => 6,
            'has_external_customer' => '0',
            'requires_contract' => '1',
            'criticality' => ProjectCriticality::Low->value,
            'override_profile' => '0',
        ])->assertRedirect(route('projects.show', $project));

        $project->refresh();
        $this->assertSame(ProjectProfile::Formal, $project->suggested_profile);
        $this->assertSame(ProjectProfile::Formal, $project->profile);
        $this->assertNull($project->profile_override_reason);

        // Overriding without reason is rejected.
        $this->actingAs($pm)->put(route('projects.update', $project), [
            'key' => 'CALC',
            'name' => 'Dynamic Project',
            'objective' => 'Attempt override without reason.',
            'team_size' => 3,
            'duration_weeks' => 6,
            'has_external_customer' => '0',
            'requires_contract' => '1',
            'criticality' => ProjectCriticality::Low->value,
            'override_profile' => '1',
            'profile' => ProjectProfile::Lite->value,
            'profile_override_reason' => '   ',
        ])->assertSessionHasErrors(['profile_override_reason']);

        // Overriding with valid reason persists while keeping Formal as suggested.
        $this->actingAs($pm)->put(route('projects.update', $project), [
            'key' => 'CALC',
            'name' => 'Dynamic Project',
            'objective' => 'Approved override.',
            'team_size' => 3,
            'duration_weeks' => 6,
            'has_external_customer' => '0',
            'requires_contract' => '1',
            'criticality' => ProjectCriticality::Low->value,
            'suggested_profile' => ProjectProfile::Lite->value,
            'override_profile' => '1',
            'profile' => ProjectProfile::Standard->value,
            'profile_override_reason' => 'Internal contract template only.',
        ])->assertRedirect(route('projects.show', $project));

        $project->refresh();
        $this->assertSame(ProjectProfile::Formal, $project->suggested_profile);
        $this->assertSame(ProjectProfile::Standard, $project->profile);
        $this->assertSame('Internal contract template only.', $project->profile_override_reason);
    }

    public function test_patch_profile_endpoint_enforces_authorization_and_reason_validation(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $inactiveAdmin = User::factory()->inactive()->admin()->create();

        $project = Project::factory()->standard()->create([
            'key' => 'PROF',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
            'team_size' => 5,
            'duration_weeks' => 8,
            'has_external_customer' => false,
            'requires_contract' => false,
            'criticality' => ProjectCriticality::Medium,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $qa->id]);

        // Guest redirected to login.
        $this->patch(route('projects.profile.update', $project), [
            'profile' => ProjectProfile::Formal->value,
            'profile_override_reason' => 'Guest attempt',
        ])->assertRedirect(route('login'));

        // Inactive user logged out and redirected.
        $this->actingAs($inactiveAdmin)
            ->patch(route('projects.profile.update', $project), [
                'profile' => ProjectProfile::Formal->value,
                'profile_override_reason' => 'Inactive attempt',
            ])
            ->assertRedirect(route('login'));
        $this->assertGuest();

        // Unauthorized roles receive 403 Forbidden.
        foreach ([$otherPm, $po, $dev, $qa] as $unauthorized) {
            $this->actingAs($unauthorized)
                ->patch(route('projects.profile.update', $project), [
                    'profile' => ProjectProfile::Lite->value,
                    'profile_override_reason' => 'Unauthorized attempt',
                ])
                ->assertForbidden();
        }

        $project->refresh();
        $this->assertSame(ProjectProfile::Standard, $project->profile);
        $this->assertNull($project->profile_override_reason);

        // Managing PM override without reason fails validation.
        $this->actingAs($pm)
            ->patch(route('projects.profile.update', $project), [
                'profile' => ProjectProfile::Formal->value,
                'profile_override_reason' => '   ',
            ])
            ->assertSessionHasErrors(['profile_override_reason']);

        // Managing PM override with invalid profile enum fails validation.
        $this->actingAs($pm)
            ->patch(route('projects.profile.update', $project), [
                'profile' => 'enterprise',
                'profile_override_reason' => 'Invalid choice',
            ])
            ->assertSessionHasErrors(['profile']);

        // Managing PM can override to Lite with reason, hiding Sprints navigation.
        $this->actingAs($pm)
            ->patch(route('projects.profile.update', $project), [
                'profile' => ProjectProfile::Lite->value,
                'profile_override_reason' => '  Simplified workflow approved for phase one.  ',
                'suggested_profile' => ProjectProfile::Lite->value,
            ])
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('success');

        $project->refresh();
        $this->assertSame(ProjectProfile::Standard, $project->suggested_profile);
        $this->assertSame(ProjectProfile::Lite, $project->profile);
        $this->assertSame('Simplified workflow approved for phase one.', $project->profile_override_reason);

        $liteShow = $this->actingAs($pm)->get(route('projects.show', $project));
        $liteShow->assertOk()
            ->assertSee('Overridden')
            ->assertSee('Simplified workflow approved for phase one.')
            ->assertSee('Lite projects hide the Sprints page and prevent sprint operations.');

        $liteNavKeys = collect($liteShow->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertNotContains('sprints', $liteNavKeys);

        // Admin can accept the recommendation, clearing the override reason and restoring Sprints nav.
        $this->actingAs($admin)
            ->patch(route('projects.profile.update', $project), [
                'profile' => ProjectProfile::Standard->value,
                'profile_override_reason' => 'Ignored when accepting recommendation',
            ])
            ->assertRedirect(route('projects.show', $project))
            ->assertSessionHas('success');

        $project->refresh();
        $this->assertSame(ProjectProfile::Standard, $project->suggested_profile);
        $this->assertSame(ProjectProfile::Standard, $project->profile);
        $this->assertNull($project->profile_override_reason);

        $standardShow = $this->actingAs($admin)->get(route('projects.show', $project));
        $standardShow->assertOk()->assertDontSee('Overridden');

        $standardNavKeys = collect($standardShow->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertContains('sprints', $standardNavKeys);
    }

    public function test_legacy_record_with_drifted_suggestion_is_preserved_on_view(): void
    {
        $pm = User::factory()->projectManager()->create();

        // Simulate a pre-SF-108 record stored with Standard despite Lite attributes.
        $legacy = Project::factory()->create([
            'key' => 'LEG1',
            'name' => 'Legacy Project',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
            'team_size' => 2,
            'duration_weeks' => 4,
            'has_external_customer' => false,
            'requires_contract' => false,
            'criticality' => ProjectCriticality::Low,
            'suggested_profile' => ProjectProfile::Standard,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => null,
        ]);

        $response = $this->actingAs($pm)->get(route('projects.show', $legacy));
        $response->assertOk()
            ->assertSee('Based on current project attributes, the recommended profile is')
            ->assertSee('Existing saved values are preserved until updated.')
            ->assertSee('Recommendation Explanation');

        // GET request must not mutate the database record.
        $legacy->refresh();
        $this->assertSame(ProjectProfile::Standard, $legacy->suggested_profile);
        $this->assertSame(ProjectProfile::Standard, $legacy->profile);
        $this->assertNull($legacy->profile_override_reason);
    }

    public function test_index_displays_suggested_caption_only_when_overridden_and_views_stay_clean(): void
    {
        $admin = User::factory()->admin()->create();
        $dev = User::factory()->developer()->create();

        $overridden = Project::factory()->formal()->create([
            'key' => 'OVRL',
            'name' => 'Overridden Project',
            'suggested_profile' => ProjectProfile::Formal,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => 'Approved waiver',
        ]);
        $matched = Project::factory()->lite()->create([
            'key' => 'MTCH',
            'name' => 'Matched Project',
            'suggested_profile' => ProjectProfile::Lite,
            'profile' => ProjectProfile::Lite,
            'profile_override_reason' => null,
        ]);

        ProjectMember::factory()->create(['project_id' => $overridden->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $matched->id, 'user_id' => $dev->id]);

        // Admin index shows Suggested: Formal only once (for overridden row).
        $index = $this->actingAs($admin)->get(route('projects.index'));
        $index->assertOk()
            ->assertSee('Overridden Project')
            ->assertSee('Matched Project')
            ->assertSee('Suggested: Formal')
            ->assertDontSee('Suggested: Lite')
            ->assertDontSee('SF-')
            ->assertDontSee('github.com')
            ->assertDontSee('AI-LOG')
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2013}");

        // Search/filter still returns overridden project accurately.
        $filtered = $this->actingAs($admin)->get(route('projects.index', [
            'search' => 'Overridden',
            'profile' => ProjectProfile::Standard->value,
        ]));
        $filtered->assertOk()->assertSee('Suggested: Formal');
        $this->assertSame(['Overridden Project'], $filtered->viewData('projects')->pluck('name')->all());

        // Developer sees detail recommendation explanation but no Change Profile override button.
        $devShow = $this->actingAs($dev)->get(route('projects.show', $overridden));
        $devShow->assertOk()
            ->assertSee('Recommendation Explanation')
            ->assertSee('Approved waiver')
            ->assertDontSee('Change Profile');

        // Create and Edit forms render recommendation preview without internal metadata or dashes.
        foreach ([route('projects.create'), route('projects.edit', $overridden)] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('Profile Recommendation')
                ->assertSee('Accept recommended profile')
                ->assertSee('Override profile')
                ->assertDontSee('SF-')
                ->assertDontSee('github.com')
                ->assertDontSee('AI-LOG')
                ->assertDontSee("\u{2014}")
                ->assertDontSee("\u{2013}");
        }
    }

    public function test_index_displays_stale_recommendation_warning_distinct_from_override(): void
    {
        $admin = User::factory()->admin()->create();

        Project::factory()->create([
            'key' => 'DRFT',
            'name' => 'Drifted Formal Candidate',
            'team_size' => 5,
            'duration_weeks' => 8,
            'has_external_customer' => true,
            'requires_contract' => true,
            'criticality' => ProjectCriticality::High,
            'suggested_profile' => ProjectProfile::Standard,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => null,
        ]);

        Project::factory()->formal()->create([
            'key' => 'OVRD',
            'name' => 'Intentional Override Project',
            'suggested_profile' => ProjectProfile::Formal,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => 'Approved waiver for phase one.',
        ]);

        $response = $this->actingAs($admin)->get(route('projects.index'));
        $response->assertOk()
            ->assertSee('Drifted Formal Candidate')
            ->assertSee('Recommended: Formal')
            ->assertSee('Intentional Override Project')
            ->assertSee('Suggested: Formal')
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2013}");
    }
}
