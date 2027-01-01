<?php

namespace Tests\Unit;

use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkItemServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_work_item_service_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_summary_counts_exclude_soft_deleted_and_other_project_items(): void
    {
        $service = app(WorkItemService::class);
        $project = Project::factory()->create(['key' => 'ECP']);
        $otherProject = Project::factory()->create(['key' => 'WEB']);
        $member = User::factory()->developer()->create();

        WorkItem::factory()->forProject($project)->epic()->create();
        WorkItem::factory()->forProject($project)->story()->assignedTo($member)->create();
        WorkItem::factory()->forProject($project)->task()->create();
        $deletedBug = WorkItem::factory()->forProject($project)->bug()->create();
        $deletedBug->delete();
        WorkItem::factory()->forProject($project)->bug()->create();

        WorkItem::factory()->forProject($otherProject)->epic()->create();

        $summary = $service->summaryCountsForProject($project);

        $this->assertSame([
            'total' => 4,
            'epics' => 1,
            'stories' => 1,
            'tasks' => 1,
            'bugs' => 1,
            'unassigned' => 3,
        ], $summary);
    }

    public function test_available_epics_exclude_non_epics_deleted_self_and_other_projects(): void
    {
        $service = app(WorkItemService::class);
        $project = Project::factory()->create(['key' => 'ECP']);
        $otherProject = Project::factory()->create(['key' => 'WEB']);

        $activeEpic = WorkItem::factory()->forProject($project)->epic()->create();
        $excludedEpic = WorkItem::factory()->forProject($project)->epic()->create();
        $deletedEpic = WorkItem::factory()->forProject($project)->epic()->create();
        $deletedEpic->delete();
        WorkItem::factory()->forProject($project)->story()->create();
        WorkItem::factory()->forProject($otherProject)->epic()->create();

        $epics = $service->availableEpicsForProject($project, $excludedEpic);

        $this->assertSame([$activeEpic->id], $epics->pluck('id')->all());
    }

    public function test_eligible_assignees_require_active_explicit_project_membership(): void
    {
        $service = app(WorkItemService::class);
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $activeMember = User::factory()->developer()->create(['name' => 'Active Dev']);
        $inactiveMember = User::factory()->inactive()->qa()->create(['name' => 'Inactive QA']);
        $otherMember = User::factory()->developer()->create(['name' => 'Other Dev']);

        $project = Project::factory()->create([
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);
        $otherProject = Project::factory()->create();

        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $activeMember->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $inactiveMember->id]);
        ProjectMember::factory()->create(['project_id' => $otherProject->id, 'user_id' => $otherMember->id]);

        $eligible = $service->eligibleAssigneesForProject($project);

        $this->assertSame([$activeMember->id], $eligible->pluck('id')->all());
        $this->assertTrue($service->isEligibleAssignee($project, $activeMember->id));
        $this->assertFalse($service->isEligibleAssignee($project, $inactiveMember->id));
        $this->assertFalse($service->isEligibleAssignee($project, $otherMember->id));
        $this->assertFalse($service->isEligibleAssignee($project, $pm->id));
        $this->assertFalse($service->isEligibleAssignee($project, $po->id));
    }

    public function test_would_create_cycle_detects_self_and_ancestor_loops(): void
    {
        $service = app(WorkItemService::class);
        $project = Project::factory()->create(['key' => 'CYC']);

        $grandparent = WorkItem::factory()->forProject($project)->epic()->create();
        $parent = WorkItem::factory()->forProject($project)->story()->withParent($grandparent)->create();
        $child = WorkItem::factory()->forProject($project)->task()->create();
        $child->parent_id = $parent->id;
        $child->save();

        // Self-reference
        $this->assertTrue($service->wouldCreateCycle($project, $grandparent, $grandparent->id));
        // Direct descendant loop
        $this->assertTrue($service->wouldCreateCycle($project, $grandparent, $parent->id));
        // Multi-level descendant loop
        $this->assertTrue($service->wouldCreateCycle($project, $grandparent, $child->id));
        // Unrelated Epic is safe
        $otherEpic = WorkItem::factory()->forProject($project)->epic()->create();
        $this->assertFalse($service->wouldCreateCycle($project, $parent, $otherEpic->id));
    }

    public function test_service_blocks_deleting_epic_with_active_children_and_allows_after_detach(): void
    {
        $service = app(WorkItemService::class);
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->create(['manager_id' => $pm->id, 'created_by' => $pm->id]);
        $epic = WorkItem::factory()->forProject($project)->epic()->create();
        $child = WorkItem::factory()->forProject($project)->story()->withParent($epic)->create();

        try {
            $service->delete($project, $epic);
            $this->fail('Expected ValidationException when deleting an Epic with active children.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('work_item', $exception->errors());
        }

        $this->assertNull($epic->fresh()->deleted_at);
        $this->assertSame($epic->id, $child->fresh()->parent_id);

        // Detach child then delete succeeds.
        $service->update($pm, $project, $child, [
            'title' => $child->title,
            'type' => WorkItemType::Story->value,
            'priority' => $child->priority->value,
            'story_points' => $child->story_points,
            'parent_id' => null,
        ]);

        $deletedKey = $service->delete($project, $epic->fresh());

        $this->assertSame($epic->item_key, $deletedKey);
        $this->assertSoftDeleted('work_items', ['id' => $epic->id]);
        $this->assertNull($child->fresh()->parent_id);
    }
}
