<?php

namespace Tests\Unit;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\BoardColumn;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\BoardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BoardServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_service_unit_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_ensure_default_columns_creates_expected_defaults_and_is_idempotent(): void
    {
        $project = Project::factory()->active()->create();
        $service = app(BoardService::class);

        $columns = $service->ensureDefaultColumns($project);

        $this->assertCount(4, $columns);
        $this->assertSame(
            [
                ['To Do', 'todo', 1, null],
                ['In Progress', 'in_progress', 2, 5],
                ['Review', 'review', 3, 3],
                ['Done', 'done', 4, null],
            ],
            $columns->map(static fn (BoardColumn $column): array => [
                $column->name,
                $column->status->value,
                $column->position,
                $column->wip_limit,
            ])->all()
        );

        // Calling again must not duplicate columns or overwrite custom settings.
        $inProgress = $columns->firstWhere('status', WorkItemStatus::InProgress);
        $inProgress->update(['name' => 'Doing', 'wip_limit' => 8]);

        $secondPass = $service->ensureDefaultColumns($project);

        $this->assertCount(4, $secondPass);
        $this->assertDatabaseCount('board_columns', 4);
        $updatedInProgress = $secondPass->firstWhere('status', WorkItemStatus::InProgress);
        $this->assertSame('Doing', $updatedInProgress->name);
        $this->assertSame(8, $updatedInProgress->wip_limit);
    }

    public function test_ensure_default_columns_resolves_position_collisions_for_partial_configuration(): void
    {
        $project = Project::factory()->active()->create();

        // Pre-insert Review at position 1 to simulate a customized partial board.
        BoardColumn::factory()
            ->forProject($project)
            ->status(WorkItemStatus::Review, 'Code Review')
            ->position(1)
            ->wipLimit(2)
            ->create();

        $columns = app(BoardService::class)->ensureDefaultColumns($project);

        $this->assertCount(4, $columns);
        $this->assertCount(4, $columns->pluck('position')->unique());

        $review = $columns->firstWhere('status', WorkItemStatus::Review);
        $this->assertSame('Code Review', $review->name);
        $this->assertSame(1, $review->position);
        $this->assertSame(2, $review->wip_limit);
    }

    public function test_normalize_and_detect_active_filters_sanitize_invalid_values(): void
    {
        $service = app(BoardService::class);

        $clean = $service->normalizeFilters([
            'search' => '  '.str_repeat('a', 120).'  ',
            'type' => 'invalid-type',
            'priority' => WorkItemPriority::Urgent->value,
            'epic' => 'abc',
            'assignee' => '-5',
        ]);

        $this->assertSame(100, mb_strlen($clean['search']));
        $this->assertSame('', $clean['type']);
        $this->assertSame(WorkItemPriority::Urgent->value, $clean['priority']);
        $this->assertSame('', $clean['epic']);
        $this->assertSame('', $clean['assignee']);
        $this->assertTrue($service->hasActiveFilters($clean));

        $special = $service->normalizeFilters([
            'epic' => 'none',
            'assignee' => 'unassigned',
            'type' => WorkItemType::Bug->value,
        ]);

        $this->assertSame('none', $special['epic']);
        $this->assertSame('unassigned', $special['assignee']);
        $this->assertSame(WorkItemType::Bug->value, $special['type']);

        $empty = $service->normalizeFilters([
            'search' => '   ',
            'type' => 'unknown',
        ]);

        $this->assertFalse($service->hasActiveFilters($empty));
    }

    public function test_get_board_data_orders_cards_by_board_position_backlog_position_then_item_number(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $itemOne = WorkItem::factory()->forProject($project)->todo()->create(['title' => 'First Default']);
        $itemTwo = WorkItem::factory()->forProject($project)->todo()->create(['title' => 'Second Backlog Pos']);
        $itemThree = WorkItem::factory()->forProject($project)->todo()->create(['title' => 'Third First Board Pos']);
        $itemFour = WorkItem::factory()->forProject($project)->todo()->create(['title' => 'Fourth Top Backlog']);

        $itemOne->forceFill(['board_position' => 2, 'backlog_position' => 5])->save();
        $itemTwo->forceFill(['board_position' => 0, 'backlog_position' => 2])->save();
        $itemThree->forceFill(['board_position' => 1, 'backlog_position' => 1])->save();
        $itemFour->forceFill(['board_position' => 0, 'backlog_position' => 1])->save();

        $service = app(BoardService::class);
        $data = $service->getBoardData($pm, $project, $service->normalizeFilters([]));

        $todoColumn = collect($data['columns'])->firstWhere('status', WorkItemStatus::Todo);
        $this->assertSame(
            [$itemFour->id, $itemTwo->id, $itemThree->id, $itemOne->id],
            $todoColumn['items']->pluck('id')->all()
        );
    }

    public function test_evaluate_wip_handles_unlimited_ok_at_limit_and_exceeded_states(): void
    {
        $this->assertSame([
            'limit' => null,
            'count' => 12,
            'state' => 'unlimited',
            'is_at_limit' => false,
            'is_exceeded' => false,
            'overflow' => 0,
        ], BoardColumn::evaluateWip(12, null));

        $this->assertSame([
            'limit' => 5,
            'count' => 3,
            'state' => 'ok',
            'is_at_limit' => false,
            'is_exceeded' => false,
            'overflow' => 0,
        ], BoardColumn::evaluateWip(3, 5));

        $this->assertSame([
            'limit' => 5,
            'count' => 5,
            'state' => 'at_limit',
            'is_at_limit' => true,
            'is_exceeded' => false,
            'overflow' => 0,
        ], BoardColumn::evaluateWip(5, 5));

        $this->assertSame([
            'limit' => 3,
            'count' => 5,
            'state' => 'exceeded',
            'is_at_limit' => false,
            'is_exceeded' => true,
            'overflow' => 2,
        ], BoardColumn::evaluateWip(5, 3));
    }

    public function test_get_board_data_calculates_wip_from_unfiltered_column_counts(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $service = app(BoardService::class);
        $service->ensureDefaultColumns($project);

        // Create 4 Review items (default Review WIP limit is 3).
        WorkItem::factory()->forProject($project)->review()->count(3)->create([
            'priority' => WorkItemPriority::Low,
        ]);
        WorkItem::factory()->forProject($project)->review()->create([
            'priority' => WorkItemPriority::Urgent,
        ]);

        $filtered = $service->getBoardData($pm, $project, $service->normalizeFilters([
            'priority' => WorkItemPriority::Urgent->value,
        ]));

        $review = collect($filtered['columns'])->firstWhere('status', WorkItemStatus::Review);
        $this->assertSame(1, $review['count']);
        $this->assertSame(4, $review['total_count']);
        $this->assertSame(3, $review['wip_limit']);
        $this->assertSame('exceeded', $review['wip']['state']);
        $this->assertTrue($review['wip']['is_exceeded']);
        $this->assertSame(1, $review['wip']['overflow']);
        $this->assertCount(1, $filtered['exceededColumns']);
        $this->assertSame('review', $filtered['exceededColumns'][0]['status']);
    }

    public function test_update_wip_limits_persists_null_and_integers_while_preserving_column_metadata(): void
    {
        $project = Project::factory()->active()->create();
        $service = app(BoardService::class);
        $columns = $service->ensureDefaultColumns($project);
        $review = $columns->firstWhere('status', WorkItemStatus::Review);
        $review->update(['name' => 'Peer Review']);

        $updated = $service->updateWipLimits($project, [
            'todo' => 10,
            'in_progress' => null,
            'review' => 2,
            'done' => 50,
        ]);

        $byStatus = $updated->keyBy(static fn (BoardColumn $col): string => $col->status->value);
        $this->assertSame(10, $byStatus['todo']->wip_limit);
        $this->assertNull($byStatus['in_progress']->wip_limit);
        $this->assertSame(2, $byStatus['review']->wip_limit);
        $this->assertSame('Peer Review', $byStatus['review']->name);
        $this->assertSame(3, $byStatus['review']->position);
        $this->assertSame(50, $byStatus['done']->wip_limit);
    }

    public function test_project_wip_alerts_for_user_scopes_strictly_and_excludes_soft_deleted_items(): void
    {
        $pm = User::factory()->projectManager()->create();
        $accessible = Project::factory()->active()->create([
            'key' => 'ACC',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $inaccessible = Project::factory()->active()->create(['key' => 'SEC']);

        $service = app(BoardService::class);
        $service->ensureDefaultColumns($accessible);
        $service->ensureDefaultColumns($inaccessible);

        // Accessible: 4 active + 1 soft-deleted in Review (limit 3) -> 4/3 exceeded.
        WorkItem::factory()->forProject($accessible)->review()->count(4)->create();
        $deleted = WorkItem::factory()->forProject($accessible)->review()->create();
        $deleted->delete();

        // Accessible In Progress: 5 items (limit 5) -> at_limit, NOT exceeded alert.
        WorkItem::factory()->forProject($accessible)->inProgress()->count(5)->create();

        // Inaccessible: 6 items in Review (limit 3) -> must never leak to PM.
        WorkItem::factory()->forProject($inaccessible)->review()->count(6)->create();

        $alerts = $service->projectWipAlertsForUser($pm);

        $this->assertCount(1, $alerts);
        $this->assertSame('ACC', $alerts[0]['project_key']);
        $this->assertSame('review', $alerts[0]['status']);
        $this->assertSame(4, $alerts[0]['count']);
        $this->assertSame(3, $alerts[0]['limit']);
        $this->assertSame(1, $alerts[0]['overflow']);
    }
}
