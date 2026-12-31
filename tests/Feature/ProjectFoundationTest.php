<?php

namespace Tests\Feature;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Enums\UserRole;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProjectFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_foundation_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_projects_and_project_members_tables_have_required_columns_and_indexes(): void
    {
        $this->assertTrue(Schema::hasColumns('projects', [
            'id',
            'key',
            'name',
            'objective',
            'description',
            'manager_id',
            'product_owner_id',
            'created_by',
            'team_size',
            'duration_weeks',
            'start_date',
            'end_date',
            'has_external_customer',
            'requires_contract',
            'criticality',
            'suggested_profile',
            'profile',
            'profile_override_reason',
            'status',
            'activated_at',
            'next_item_number',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('projects', ['key'], 'unique'));
        $this->assertTrue(Schema::hasIndex('projects', ['status']));
        $this->assertTrue(Schema::hasIndex('projects', ['profile']));

        $this->assertTrue(Schema::hasColumns('project_members', [
            'id',
            'project_id',
            'user_id',
            'added_by',
            'joined_at',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('project_members', ['project_id', 'user_id'], 'unique'));
    }

    public function test_project_keys_must_be_unique(): void
    {
        Project::factory()->create(['key' => 'WEB']);

        $this->expectException(QueryException::class);

        Project::factory()->create(['key' => 'WEB']);
    }

    public function test_duplicate_project_memberships_are_rejected(): void
    {
        $project = Project::factory()->create();
        $developer = User::factory()->developer()->create();

        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $developer->id,
        ]);

        $this->expectException(QueryException::class);

        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $developer->id,
        ]);
    }

    public function test_project_defaults_casts_and_relationships_work(): void
    {
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();

        $project = Project::factory()->formal()->withProductOwner($po)->create([
            'key' => 'MOB',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $membership = ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $dev->id,
            'added_by' => $pm->id,
        ]);

        $fresh = $project->fresh();

        $this->assertSame(ProjectStatus::Draft, $fresh->status);
        $this->assertSame(ProjectProfile::Formal, $fresh->profile);
        $this->assertSame(ProjectProfile::Formal, $fresh->suggested_profile);
        $this->assertSame(ProjectCriticality::High, $fresh->criticality);
        $this->assertSame(1, $fresh->next_item_number);
        $this->assertTrue($fresh->isDraft());
        $this->assertFalse($fresh->isActive());
        $this->assertTrue($fresh->supportsSprints());
        $this->assertTrue($fresh->isManagedBy($pm));

        $this->assertSame($pm->id, $fresh->manager->id);
        $this->assertSame($po->id, $fresh->productOwner->id);
        $this->assertSame($pm->id, $fresh->creator->id);
        $this->assertCount(1, $fresh->memberships);
        $this->assertCount(1, $fresh->members);
        $this->assertSame($dev->id, $fresh->members->first()->id);
        $this->assertSame($pm->id, $membership->addedBy->id);

        $this->assertCount(1, $pm->managedProjects);
        $this->assertCount(1, $pm->createdProjects);
        $this->assertCount(1, $po->ownedProjects);
        $this->assertCount(1, $dev->projects);
        $this->assertCount(1, $dev->projectMemberships);
    }

    public function test_mass_assignment_protects_sensitive_project_and_member_fields(): void
    {
        $pm = User::factory()->projectManager()->create();
        $otherUser = User::factory()->admin()->create();

        $project = new Project([
            'key' => 'SEC',
            'name' => 'Security Check',
            'objective' => 'Verify guarded fields.',
            'manager_id' => $pm->id,
            'team_size' => 4,
            'duration_weeks' => 8,
            'criticality' => ProjectCriticality::Medium->value,
            'suggested_profile' => ProjectProfile::Standard->value,
            'profile' => ProjectProfile::Standard->value,
            'status' => ProjectStatus::Active->value,
            'activated_at' => now(),
            'next_item_number' => 99,
            'created_by' => $otherUser->id,
        ]);

        $this->assertSame(ProjectStatus::Draft, $project->status);
        $this->assertNull($project->activated_at);
        $this->assertSame(1, $project->next_item_number);
        $this->assertNull($project->created_by);

        $project->forceFill(['created_by' => $pm->id])->save();

        $dev = User::factory()->developer()->create();
        $member = ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $dev->id,
            'added_by' => $otherUser->id,
        ]);

        $this->assertNull($member->fresh()->added_by);
    }

    public function test_has_member_uses_eager_loaded_relations_without_extra_queries(): void
    {
        $project = Project::factory()->create();
        $dev = User::factory()->developer()->create();
        $outsider = User::factory()->qa()->create();

        ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $dev->id,
        ]);

        $loadedWithMembers = Project::with('members')->findOrFail($project->id);
        DB::enableQueryLog();
        $this->assertTrue($loadedWithMembers->hasMember($dev));
        $this->assertFalse($loadedWithMembers->hasMember($outsider));
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();

        $loadedWithMemberships = Project::with('memberships')->findOrFail($project->id);
        DB::enableQueryLog();
        $this->assertTrue($loadedWithMemberships->hasMember($dev));
        $this->assertFalse($loadedWithMemberships->hasMember($outsider));
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_accessible_by_scope_filters_projects_by_role_and_membership(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $managed = Project::factory()->create(['manager_id' => $pm->id, 'created_by' => $pm->id]);
        $createdByPm = Project::factory()->create(['manager_id' => $otherPm->id, 'created_by' => $pm->id]);
        $ownedByPo = Project::factory()->withProductOwner($po)->create(['manager_id' => $otherPm->id, 'created_by' => $otherPm->id]);
        $memberProject = Project::factory()->create(['manager_id' => $otherPm->id, 'created_by' => $otherPm->id]);
        $unrelated = Project::factory()->create(['manager_id' => $otherPm->id, 'created_by' => $otherPm->id]);

        ProjectMember::factory()->create(['project_id' => $memberProject->id, 'user_id' => $pm->id]);
        ProjectMember::factory()->create(['project_id' => $memberProject->id, 'user_id' => $po->id]);
        ProjectMember::factory()->create(['project_id' => $memberProject->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $ownedByPo->id, 'user_id' => $qa->id]);

        $this->assertEqualsCanonicalizing(
            [$managed->id, $createdByPm->id, $ownedByPo->id, $memberProject->id, $unrelated->id],
            Project::accessibleBy($admin)->pluck('id')->all()
        );

        $this->assertEqualsCanonicalizing(
            [$managed->id, $createdByPm->id, $memberProject->id],
            Project::accessibleBy($pm)->pluck('id')->all()
        );

        $this->assertEqualsCanonicalizing(
            [$ownedByPo->id, $memberProject->id],
            Project::accessibleBy($po)->pluck('id')->all()
        );

        $this->assertSame([$memberProject->id], Project::accessibleBy($dev)->pluck('id')->all());
        $this->assertSame([$ownedByPo->id], Project::accessibleBy($qa)->pluck('id')->all());
        $this->assertSame([], Project::accessibleBy($inactiveAdmin)->pluck('id')->all());
    }

    public function test_user_role_convenience_helpers_match_enum(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($pm->isProjectManager());
        $this->assertTrue($po->isProductOwner());
        $this->assertTrue($dev->isDeveloper());
        $this->assertTrue($qa->isQA());
        $this->assertTrue($pm->hasAnyRole(UserRole::Admin, UserRole::ProjectManager));
        $this->assertFalse($dev->hasAnyRole(UserRole::Admin, UserRole::ProjectManager));
    }
}
