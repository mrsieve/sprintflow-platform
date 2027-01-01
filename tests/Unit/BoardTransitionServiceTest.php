<?php

namespace Tests\Unit;

use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\BoardTransitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class BoardTransitionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_transition_service_unit_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_first_move_to_in_progress_sets_started_at_and_records_history(): void
    {
        $actor = User::factory()->developer()->create();
        $project = Project::factory()->active()->create();
        $item = WorkItem::factory()->forProject($project)->todo()->create([
            'status_changed_at' => Carbon::parse('2027-01-01 08:00:00'),
        ]);

        Carbon::setTestNow('2027-01-02 10:15:00');
        try {
            $result = app(BoardTransitionService::class)->transition(
                $actor,
                $project,
                $item,
                WorkItemStatus::InProgress,
                0
            );
        } finally {
            Carbon::setTestNow();
        }

        $this->assertTrue($result['changed']);
        $this->assertTrue($result['status_changed']);
        $this->assertInstanceOf(StatusHistory::class, $result['history']);

        $fresh = $item->fresh();
        $this->assertSame(WorkItemStatus::InProgress, $fresh->status);
        $this->assertSame('2027-01-02 10:15:00', $fresh->started_at?->format('Y-m-d H:i:s'));
        $this->assertNull($fresh->done_at);
        $this->assertSame(0, $fresh->reopened_count);
        $this->assertSame('2027-01-02 10:15:00', $fresh->status_changed_at?->format('Y-m-d H:i:s'));

        $this->assertDatabaseHas('status_histories', [
            'work_item_id' => $item->id,
            'from_status' => WorkItemStatus::Todo->value,
            'to_status' => WorkItemStatus::InProgress->value,
            'changed_by' => $actor->id,
            'changed_at' => '2027-01-02 10:15:00',
        ]);
    }

    public function test_subsequent_move_to_in_progress_preserves_original_started_at(): void
    {
        $actor = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create();
        $item = WorkItem::factory()->forProject($project)->todo()->create();
        $service = app(BoardTransitionService::class);

        Carbon::setTestNow('2027-01-02 09:00:00');
        $service->transition($actor, $project, $item, WorkItemStatus::InProgress);

        Carbon::setTestNow('2027-01-03 11:00:00');
        $service->transition($actor, $project, $item->fresh(), WorkItemStatus::Todo);

        Carbon::setTestNow('2027-01-04 14:30:00');
        $service->transition($actor, $project, $item->fresh(), WorkItemStatus::InProgress);
        Carbon::setTestNow();

        $fresh = $item->fresh();
        $this->assertSame('2027-01-02 09:00:00', $fresh->started_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-04 14:30:00', $fresh->status_changed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('status_histories', 3);
    }

    public function test_direct_jump_to_review_or_done_keeps_started_at_null_and_done_sets_done_at(): void
    {
        $actor = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create();
        $itemA = WorkItem::factory()->forProject($project)->todo()->create();
        $itemB = WorkItem::factory()->forProject($project)->todo()->create();
        $service = app(BoardTransitionService::class);

        Carbon::setTestNow('2027-01-02 15:00:00');
        $service->transition($actor, $project, $itemA, WorkItemStatus::Review);
        $service->transition($actor, $project, $itemB, WorkItemStatus::Done);
        Carbon::setTestNow();

        $freshA = $itemA->fresh();
        $this->assertSame(WorkItemStatus::Review, $freshA->status);
        $this->assertNull($freshA->started_at);
        $this->assertNull($freshA->done_at);

        $freshB = $itemB->fresh();
        $this->assertSame(WorkItemStatus::Done, $freshB->status);
        $this->assertNull($freshB->started_at);
        $this->assertSame('2027-01-02 15:00:00', $freshB->done_at?->format('Y-m-d H:i:s'));
    }

    public function test_reopening_from_done_clears_done_at_increments_reopened_count_and_preserves_started_at(): void
    {
        $actor = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create();
        $item = WorkItem::factory()->forProject($project)->todo()->create();
        $service = app(BoardTransitionService::class);

        Carbon::setTestNow('2027-01-02 09:00:00');
        $service->transition($actor, $project, $item, WorkItemStatus::InProgress);

        Carbon::setTestNow('2027-01-03 16:00:00');
        $service->transition($actor, $project, $item->fresh(), WorkItemStatus::Done);

        $doneItem = $item->fresh();
        $this->assertSame('2027-01-03 16:00:00', $doneItem->done_at?->format('Y-m-d H:i:s'));
        $this->assertSame(0, $doneItem->reopened_count);

        // First reopen: Done -> Review
        Carbon::setTestNow('2027-01-04 10:00:00');
        $service->transition($actor, $project, $doneItem, WorkItemStatus::Review);

        $reopenedOnce = $item->fresh();
        $this->assertNull($reopenedOnce->done_at);
        $this->assertSame(1, $reopenedOnce->reopened_count);
        $this->assertTrue($reopenedOnce->isReopened());
        $this->assertSame('2027-01-02 09:00:00', $reopenedOnce->started_at?->format('Y-m-d H:i:s'));

        // Complete again and reopen into In Progress
        Carbon::setTestNow('2027-01-05 12:00:00');
        $service->transition($actor, $project, $reopenedOnce, WorkItemStatus::Done);

        Carbon::setTestNow('2027-01-06 08:30:00');
        $service->transition($actor, $project, $item->fresh(), WorkItemStatus::InProgress);
        Carbon::setTestNow();

        $reopenedTwice = $item->fresh();
        $this->assertNull($reopenedTwice->done_at);
        $this->assertSame(2, $reopenedTwice->reopened_count);
        $this->assertSame('2027-01-02 09:00:00', $reopenedTwice->started_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('status_histories', 5);
    }

    public function test_same_column_reorder_updates_positions_without_history_or_timestamp_changes(): void
    {
        $actor = User::factory()->developer()->create();
        $project = Project::factory()->active()->create();
        $originalTime = Carbon::parse('2027-01-01 09:00:00');

        $a = WorkItem::factory()->forProject($project)->inProgress()->create([
            'started_at' => $originalTime,
            'status_changed_at' => $originalTime,
            'board_position' => 0,
        ]);
        $b = WorkItem::factory()->forProject($project)->inProgress()->create([
            'started_at' => $originalTime,
            'status_changed_at' => $originalTime,
            'board_position' => 1,
        ]);
        $c = WorkItem::factory()->forProject($project)->inProgress()->create([
            'started_at' => $originalTime,
            'status_changed_at' => $originalTime,
            'board_position' => 2,
        ]);

        Carbon::setTestNow('2027-01-05 17:00:00');
        try {
            $result = app(BoardTransitionService::class)->transition(
                $actor,
                $project,
                $c,
                WorkItemStatus::InProgress,
                0
            );
        } finally {
            Carbon::setTestNow();
        }

        $this->assertTrue($result['changed']);
        $this->assertFalse($result['status_changed']);
        $this->assertNull($result['history']);
        $this->assertDatabaseCount('status_histories', 0);

        $this->assertSame(0, $c->fresh()->board_position);
        $this->assertSame(1, $a->fresh()->board_position);
        $this->assertSame(2, $b->fresh()->board_position);
        $this->assertSame('2027-01-01 09:00:00', $c->fresh()->started_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2027-01-01 09:00:00', $c->fresh()->status_changed_at?->format('Y-m-d H:i:s'));
    }

    public function test_same_column_noop_performs_no_writes_and_creates_no_history(): void
    {
        $actor = User::factory()->developer()->create();
        $project = Project::factory()->active()->create();
        $item = WorkItem::factory()->forProject($project)->todo()->create(['board_position' => 0]);

        $service = app(BoardTransitionService::class);
        $resultWithoutPos = $service->transition($actor, $project, $item, WorkItemStatus::Todo, null);
        $resultSamePos = $service->transition($actor, $project, $item, WorkItemStatus::Todo, 0);

        $this->assertFalse($resultWithoutPos['changed']);
        $this->assertFalse($resultWithoutPos['status_changed']);
        $this->assertNull($resultWithoutPos['history']);
        $this->assertFalse($resultSamePos['changed']);
        $this->assertFalse($resultSamePos['status_changed']);
        $this->assertDatabaseCount('status_histories', 0);
    }

    public function test_cross_column_transition_reindexes_source_and_target_columns_deterministically(): void
    {
        $actor = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create();

        $todo1 = WorkItem::factory()->forProject($project)->todo()->create(['story_points' => 2]);
        $todo2 = WorkItem::factory()->forProject($project)->todo()->create(['story_points' => 3]);
        $todo3 = WorkItem::factory()->forProject($project)->todo()->create(['story_points' => 5]);
        $ip1 = WorkItem::factory()->forProject($project)->inProgress()->create(['story_points' => 8]);

        $result = app(BoardTransitionService::class)->transition(
            $actor,
            $project,
            $todo2,
            WorkItemStatus::InProgress,
            0
        );

        $this->assertSame(0, $todo1->fresh()->board_position);
        $this->assertSame(1, $todo3->fresh()->board_position);
        $this->assertSame(0, $todo2->fresh()->board_position);
        $this->assertSame(1, $ip1->fresh()->board_position);

        $this->assertSame(2, $result['summary']['todo']);
        $this->assertSame(2, $result['summary']['in_progress']);
        $this->assertSame(7, $result['summary']['column_points']['todo']);
        $this->assertSame(11, $result['summary']['column_points']['in_progress']);
    }

    public function test_stale_expected_from_status_throws_conflict_without_mutating_state(): void
    {
        $actor = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create();
        $item = WorkItem::factory()->forProject($project)->review()->create();

        try {
            app(BoardTransitionService::class)->transition(
                $actor,
                $project,
                $item,
                WorkItemStatus::Done,
                0,
                WorkItemStatus::InProgress
            );
            $this->fail('Expected ConflictHttpException when expectedFromStatus mismatches.');
        } catch (ConflictHttpException) {
            $this->assertTrue(true);
        }

        $this->assertSame(WorkItemStatus::Review, $item->fresh()->status);
        $this->assertDatabaseCount('status_histories', 0);
    }

    public function test_cross_project_and_soft_deleted_work_items_return_404(): void
    {
        $actor = User::factory()->admin()->create();
        $projectA = Project::factory()->active()->create();
        $projectB = Project::factory()->active()->create();
        $foreignItem = WorkItem::factory()->forProject($projectB)->todo()->create();
        $deletedItem = WorkItem::factory()->forProject($projectA)->todo()->create();
        $deletedItem->delete();

        $service = app(BoardTransitionService::class);

        try {
            $service->transition($actor, $projectA, $foreignItem, WorkItemStatus::InProgress);
            $this->fail('Expected NotFoundHttpException for cross-project item.');
        } catch (NotFoundHttpException) {
            $this->assertTrue(true);
        }

        try {
            $service->transition($actor, $projectA, $deletedItem, WorkItemStatus::InProgress);
            $this->fail('Expected NotFoundHttpException for soft-deleted item.');
        } catch (NotFoundHttpException) {
            $this->assertTrue(true);
        }
    }

    public function test_transition_allows_exceeding_wip_limit_and_returns_warning_payload(): void
    {
        $actor = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create();
        $existing = WorkItem::factory()->forProject($project)->review()->count(3)->create();
        $incoming = WorkItem::factory()->forProject($project)->inProgress()->create();
        $service = app(BoardTransitionService::class);

        $result = $service->transition($actor, $project, $incoming, WorkItemStatus::Review, 0);

        $this->assertTrue($result['changed']);
        $this->assertTrue($result['status_changed']);
        $this->assertSame(WorkItemStatus::Review, $incoming->fresh()->status);
        $this->assertSame('exceeded', $result['wip']['review']['state']);
        $this->assertSame(4, $result['wip']['review']['count']);
        $this->assertSame(3, $result['wip']['review']['limit']);
        $this->assertNotNull($result['wip_warning']);
        $this->assertSame('Review exceeds its WIP limit (4/3).', $result['wip_warning']['message']);
        $this->assertCount(1, $result['exceeded_columns']);
        $this->assertDatabaseCount('status_histories', 1);

        // Same-column reorder inside an exceeded column must not emit a new warning or history record.
        $reorder = $service->transition($actor, $project, $existing->first(), WorkItemStatus::Review, 0);
        $this->assertNull($reorder['wip_warning']);
        $this->assertCount(1, $reorder['exceeded_columns']);
        $this->assertDatabaseCount('status_histories', 1);

        // Moving back out resolves the exceeded state cleanly.
        $resolved = $service->transition($actor, $project, $incoming->fresh(), WorkItemStatus::Done);
        $this->assertSame('at_limit', $resolved['wip']['review']['state']);
        $this->assertNull($resolved['wip_warning']);
        $this->assertSame([], $resolved['exceeded_columns']);
        $this->assertDatabaseCount('status_histories', 2);
    }
}
