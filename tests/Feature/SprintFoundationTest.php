<?php

namespace Tests\Feature;

use App\Enums\SprintStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SprintFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sprint_foundation_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_sprints_table_has_required_columns_indexes_and_foreign_keys(): void
    {
        $this->assertTrue(Schema::hasTable('sprints'));
        $this->assertTrue(Schema::hasColumns('sprints', [
            'id',
            'project_id',
            'name',
            'goal',
            'start_date',
            'end_date',
            'capacity_points',
            'capacity_note',
            'status',
            'created_by',
            'started_at',
            'completed_at',
            'created_at',
            'updated_at',
        ]));

        $this->assertTrue(Schema::hasIndex('sprints', ['project_id', 'status']));
        $this->assertTrue(Schema::hasIndex('sprints', ['project_id', 'start_date']));
        $this->assertTrue(Schema::hasIndex('sprints', ['project_id', 'end_date']));

        $sprintForeignKeys = Schema::getForeignKeys('sprints');
        $sprintFkColumns = array_merge(...array_map(static fn (array $fk): array => $fk['columns'], $sprintForeignKeys));
        $this->assertContains('project_id', $sprintFkColumns);
        $this->assertContains('created_by', $sprintFkColumns);

        $workItemForeignKeys = Schema::getForeignKeys('work_items');
        $sprintFk = collect($workItemForeignKeys)->first(
            static fn (array $fk): bool => in_array('sprint_id', $fk['columns'], true)
        );
        $this->assertNotNull($sprintFk);
        $this->assertSame('sprints', $sprintFk['foreign_table']);
        $this->assertSame(['id'], $sprintFk['foreign_columns']);
        $this->assertSame('set null', strtolower($sprintFk['on_delete']));
    }

    public function test_sprint_defaults_casts_and_mass_assignment_protection(): void
    {
        $project = Project::factory()->standard()->create();
        $pm = User::factory()->projectManager()->create();

        $sprint = new Sprint([
            'project_id' => 9999,
            'status' => SprintStatus::Active->value,
            'created_by' => 9999,
            'started_at' => now(),
            'completed_at' => now(),
            'name' => 'Sprint 1',
            'goal' => 'Deliver authentication and onboarding.',
            'start_date' => '2027-01-04',
            'end_date' => '2027-01-17',
            'capacity_points' => '34',
            'capacity_note' => 'Buffer for QA.',
        ]);
        $sprint->forceFill([
            'project_id' => $project->id,
            'created_by' => $pm->id,
        ])->save();

        $fresh = $sprint->fresh();

        $this->assertSame($project->id, $fresh->project_id);
        $this->assertSame($pm->id, $fresh->created_by);
        $this->assertSame(SprintStatus::Planned, $fresh->status);
        $this->assertNull($fresh->started_at);
        $this->assertNull($fresh->completed_at);
        $this->assertSame(34, $fresh->capacity_points);
        $this->assertSame('2027-01-04', $fresh->start_date->toDateString());
        $this->assertSame('2027-01-17', $fresh->end_date->toDateString());
        $this->assertTrue($fresh->isPlanned());
        $this->assertFalse($fresh->isActive());
        $this->assertFalse($fresh->isCompleted());
        $this->assertFalse($fresh->isReadOnly());
        $this->assertTrue($fresh->belongsToProject($project));
    }

    public function test_relationships_between_project_sprint_work_item_and_user(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $otherProject = Project::factory()->standard()->create();

        $laterSprint = Sprint::factory()->forProject($project)->createdBy($pm)->planned()
            ->dateRange('2027-02-01', '2027-02-14')
            ->create(['name' => 'Sprint 2']);
        $activeSprint = Sprint::factory()->forProject($project)->createdBy($pm)->active()
            ->dateRange('2027-01-18', '2027-01-31')
            ->create(['name' => 'Sprint 1']);
        $completedSprint = Sprint::factory()->forProject($project)->createdBy($pm)->completed()
            ->dateRange('2027-01-04', '2027-01-17')
            ->create(['name' => 'Sprint 0']);

        $itemInSprint = WorkItem::factory()->forProject($project)->story()->create([
            'reporter_id' => $pm->id,
        ]);
        $itemInSprint->forceFill(['sprint_id' => $activeSprint->id])->save();

        $backlogItem = WorkItem::factory()->forProject($project)->task()->create([
            'reporter_id' => $pm->id,
        ]);

        // Project -> sprints ordered by start_date, and activeSprint.
        $this->assertSame(
            [$completedSprint->id, $activeSprint->id, $laterSprint->id],
            $project->sprints->pluck('id')->all()
        );
        $this->assertSame($activeSprint->id, $project->activeSprint->id);

        // Sprint -> project, creator, workItems.
        $this->assertSame($project->id, $activeSprint->project->id);
        $this->assertSame($pm->id, $activeSprint->creator->id);
        $this->assertSame([$itemInSprint->id], $activeSprint->workItems->pluck('id')->all());
        $this->assertFalse($activeSprint->belongsToProject($otherProject));

        // WorkItem -> sprint, and backlog exclusion.
        $this->assertSame($activeSprint->id, $itemInSprint->fresh()->sprint->id);
        $this->assertNull($backlogItem->fresh()->sprint);
        $this->assertSame([$backlogItem->id], WorkItem::forProject($project)->inBacklog()->pluck('id')->all());

        // User -> createdSprints.
        $this->assertEqualsCanonicalizing(
            [$completedSprint->id, $activeSprint->id, $laterSprint->id],
            $pm->createdSprints->pluck('id')->all()
        );

        // Lifecycle helpers.
        $this->assertTrue($activeSprint->isActive());
        $this->assertFalse($activeSprint->isReadOnly());
        $this->assertTrue($completedSprint->isCompleted());
        $this->assertTrue($completedSprint->isReadOnly());
    }

    public function test_work_item_sprint_foreign_key_rejects_invalid_sprint_id(): void
    {
        $project = Project::factory()->standard()->create();
        $item = WorkItem::factory()->forProject($project)->create();

        $this->expectException(QueryException::class);
        $item->forceFill(['sprint_id' => 999999])->save();
    }

    public function test_deleting_sprint_nulls_work_item_sprint_id_without_deleting_item(): void
    {
        $project = Project::factory()->standard()->create();
        $sprint = Sprint::factory()->forProject($project)->planned()->create();
        $item = WorkItem::factory()->forProject($project)->create();
        $item->forceFill(['sprint_id' => $sprint->id])->save();

        $sprint->delete();

        $this->assertDatabaseMissing('sprints', ['id' => $sprint->id]);
        $this->assertDatabaseHas('work_items', [
            'id' => $item->id,
            'sprint_id' => null,
            'deleted_at' => null,
        ]);
    }

    public function test_deleting_project_cascades_sprints_and_work_items_cleanly(): void
    {
        $project = Project::factory()->standard()->create();
        $sprint = Sprint::factory()->forProject($project)->planned()->create();
        $item = WorkItem::factory()->forProject($project)->create();
        $item->forceFill(['sprint_id' => $sprint->id])->save();

        $project->delete();

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $this->assertDatabaseMissing('sprints', ['id' => $sprint->id]);
        $this->assertDatabaseMissing('work_items', ['id' => $item->id]);
    }

    public function test_deleting_user_who_created_sprint_is_restricted(): void
    {
        $creator = User::factory()->projectManager()->create();
        $otherManager = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->create([
            'manager_id' => $otherManager->id,
            'created_by' => $otherManager->id,
        ]);
        Sprint::factory()->forProject($project)->createdBy($creator)->create();

        $this->expectException(QueryException::class);
        $creator->delete();
    }

    public function test_sprint_scopes_and_lite_exclusion(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $standardProject = Project::factory()->standard()->withProductOwner($po)->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $formalProject = Project::factory()->formal()->create([
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);
        $liteProject = Project::factory()->lite()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        ProjectMember::factory()->create(['project_id' => $standardProject->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $formalProject->id, 'user_id' => $qa->id]);

        $planned = Sprint::factory()->forProject($standardProject)->planned()
            ->dateRange('2027-02-01', '2027-02-14')->create();
        $active = Sprint::factory()->forProject($standardProject)->active()
            ->dateRange('2027-01-18', '2027-01-31')->create();
        $completed = Sprint::factory()->forProject($formalProject)->completed()
            ->dateRange('2027-01-04', '2027-01-17')->create();
        $liteSprint = Sprint::factory()->forProject($liteProject)->planned()->create();

        // Lite project sprint is excluded even for Admin.
        $this->assertEqualsCanonicalizing(
            [$planned->id, $active->id, $completed->id],
            Sprint::accessibleBy($admin)->pluck('id')->all()
        );
        $this->assertNotContains($liteSprint->id, Sprint::accessibleBy($admin)->pluck('id')->all());

        $this->assertEqualsCanonicalizing(
            [$planned->id, $active->id],
            Sprint::accessibleBy($pm)->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$planned->id, $active->id],
            Sprint::accessibleBy($po)->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$planned->id, $active->id],
            Sprint::accessibleBy($dev)->pluck('id')->all()
        );
        $this->assertSame([$completed->id], Sprint::accessibleBy($qa)->pluck('id')->all());
        $this->assertSame([], Sprint::accessibleBy($inactiveAdmin)->pluck('id')->all());

        $this->assertSame([$active->id, $planned->id], Sprint::forProject($standardProject)->orderedByDate()->pluck('id')->all());
        $this->assertSame([$planned->id], Sprint::forProject($standardProject)->planned()->pluck('id')->all());
        $this->assertSame([$active->id], Sprint::forProject($standardProject)->active()->pluck('id')->all());
        $this->assertSame([$completed->id], Sprint::withStatus(SprintStatus::Completed)->pluck('id')->all());
        $this->assertSame([$completed->id], Sprint::completed()->pluck('id')->all());
    }

    public function test_sprint_factory_states_and_creator_default(): void
    {
        $manager = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->create([
            'manager_id' => $manager->id,
            'created_by' => $manager->id,
        ]);

        $defaultSprint = Sprint::factory()->forProject($project)->withoutGoal()->withCapacity(30, 'Holiday buffer')->create();
        $this->assertSame($manager->id, $defaultSprint->created_by);
        $this->assertNull($defaultSprint->goal);
        $this->assertSame(30, $defaultSprint->capacity_points);
        $this->assertSame('Holiday buffer', $defaultSprint->capacity_note);
        $this->assertSame(SprintStatus::Planned, $defaultSprint->status);

        $activeSprint = Sprint::factory()->active()->create();
        $this->assertSame(SprintStatus::Active, $activeSprint->status);
        $this->assertNotNull($activeSprint->started_at);
        $this->assertNull($activeSprint->completed_at);
        $this->assertTrue($activeSprint->project->supportsSprints());

        $completedSprint = Sprint::factory()->completed()->create();
        $this->assertSame(SprintStatus::Completed, $completedSprint->status);
        $this->assertNotNull($completedSprint->started_at);
        $this->assertNotNull($completedSprint->completed_at);
    }

    public function test_sprint_migrations_roll_back_and_reapply_cleanly(): void
    {
        $sprintFkMigration = require database_path('migrations/2027_01_02_000002_add_sprint_foreign_key_to_work_items_table.php');
        $createSprintsMigration = require database_path('migrations/2027_01_02_000001_create_sprints_table.php');

        $sprintFkMigration->down();
        $createSprintsMigration->down();

        $this->assertFalse(Schema::hasTable('sprints'));
        $fkColumnsAfterDown = array_merge(...array_map(
            static fn (array $fk): array => $fk['columns'],
            Schema::getForeignKeys('work_items')
        ));
        $this->assertNotContains('sprint_id', $fkColumnsAfterDown);

        $createSprintsMigration->up();
        $sprintFkMigration->up();

        $this->assertTrue(Schema::hasTable('sprints'));
        $fkColumnsAfterUp = array_merge(...array_map(
            static fn (array $fk): array => $fk['columns'],
            Schema::getForeignKeys('work_items')
        ));
        $this->assertContains('sprint_id', $fkColumnsAfterUp);
    }
}
