<?php

namespace Tests\Unit;

use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

    public function test_block_preserves_original_blocked_at_on_edit_and_unblock_clears_fields(): void
    {
        $service = app(WorkItemService::class);
        $project = Project::factory()->active()->create();
        $ownerA = User::factory()->developer()->create();
        $ownerB = User::factory()->qa()->create();
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $ownerA->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $ownerB->id]);

        $startedAt = Carbon::parse('2027-01-04 09:00:00', 'Asia/Phnom_Penh');
        $statusChangedAt = Carbon::parse('2027-01-05 09:00:00', 'Asia/Phnom_Penh');

        $item = WorkItem::factory()->forProject($project)->inProgress()->create([
            'started_at' => $startedAt,
            'status_changed_at' => $statusChangedAt,
            'board_position' => 2,
        ]);

        Carbon::setTestNow(Carbon::parse('2027-01-06 10:00:00', 'Asia/Phnom_Penh'));
        try {
            $firstBlock = $service->block($project, $item, '  Waiting for API key.  ', $ownerA->id);

            $this->assertFalse($firstBlock['was_already_blocked']);
            $this->assertSame(1, $firstBlock['blocked_count']);
            $blockedItem = $firstBlock['work_item'];
            $this->assertTrue($blockedItem->isBlocked());
            $this->assertSame('Waiting for API key.', $blockedItem->blocked_reason);
            $this->assertSame($ownerA->id, $blockedItem->blocked_owner_id);
            $this->assertSame('2027-01-06 10:00:00', $blockedItem->blocked_at?->format('Y-m-d H:i:s'));

            // Edit block details two days later: blocked_at must NOT reset.
            Carbon::setTestNow(Carbon::parse('2027-01-08 15:30:00', 'Asia/Phnom_Penh'));
            $editedBlock = $service->block($project, $blockedItem, 'Updated vendor dependency.', $ownerB->id);

            $this->assertTrue($editedBlock['was_already_blocked']);
            $this->assertSame(1, $editedBlock['blocked_count']);
            $editedItem = $editedBlock['work_item'];
            $this->assertSame('Updated vendor dependency.', $editedItem->blocked_reason);
            $this->assertSame($ownerB->id, $editedItem->blocked_owner_id);
            $this->assertSame('2027-01-06 10:00:00', $editedItem->blocked_at?->format('Y-m-d H:i:s'));

            // Lifecycle fields remain completely untouched.
            $this->assertSame('2027-01-04 09:00:00', $editedItem->started_at?->format('Y-m-d H:i:s'));
            $this->assertSame('2027-01-05 09:00:00', $editedItem->status_changed_at?->format('Y-m-d H:i:s'));
            $this->assertSame(2, $editedItem->board_position);
            $this->assertDatabaseCount('status_histories', 0);

            // Scopes filter accurately.
            $unblockedItem = WorkItem::factory()->forProject($project)->todo()->create();
            $this->assertSame([$editedItem->id], WorkItem::query()->forProject($project)->blocked()->pluck('id')->all());
            $this->assertSame([$unblockedItem->id], WorkItem::query()->forProject($project)->unblocked()->pluck('id')->all());

            // Unblock clears all four blocking columns and keeps lifecycle fields untouched.
            $unblockResult = $service->unblock($project, $editedItem);
            $this->assertTrue($unblockResult['was_blocked']);
            $this->assertSame(0, $unblockResult['blocked_count']);
            $fresh = $unblockResult['work_item']->fresh();
            $this->assertFalse($fresh->is_blocked);
            $this->assertNull($fresh->blocked_reason);
            $this->assertNull($fresh->blocked_owner_id);
            $this->assertNull($fresh->blocked_at);
            $this->assertSame('2027-01-04 09:00:00', $fresh->started_at?->format('Y-m-d H:i:s'));
            $this->assertSame('2027-01-05 09:00:00', $fresh->status_changed_at?->format('Y-m-d H:i:s'));
            $this->assertSame(2, $fresh->board_position);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_block_rejects_done_items_blank_reason_and_ineligible_owners(): void
    {
        $service = app(WorkItemService::class);
        $project = Project::factory()->active()->create();
        $otherProject = Project::factory()->active()->create();
        $member = User::factory()->developer()->create();
        $inactiveMember = User::factory()->inactive()->developer()->create();
        $otherMember = User::factory()->developer()->create();

        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $member->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $inactiveMember->id]);
        ProjectMember::factory()->create(['project_id' => $otherProject->id, 'user_id' => $otherMember->id]);

        $doneItem = WorkItem::factory()->forProject($project)->done()->create();
        $activeItem = WorkItem::factory()->forProject($project)->inProgress()->create();

        try {
            $service->block($project, $doneItem, 'Blocked after completion.', $member->id);
            $this->fail('Expected ValidationException when blocking a Done item.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('blocked_reason', $exception->errors());
        }

        try {
            $service->block($project, $activeItem, '    ', $member->id);
            $this->fail('Expected ValidationException for whitespace-only reason.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('blocked_reason', $exception->errors());
        }

        foreach ([$inactiveMember->id, $otherMember->id] as $badOwnerId) {
            try {
                $service->block($project, $activeItem, 'Valid reason.', $badOwnerId);
                $this->fail('Expected ValidationException for ineligible owner.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('blocked_owner_id', $exception->errors());
            }
        }
    }
}
