<?php

namespace Tests\Unit;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\BacklogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BacklogServiceTest extends TestCase
{
    use RefreshDatabase;

    private BacklogService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(BacklogService::class);
    }

    public function test_backlog_service_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_normalize_filters_trims_validates_enums_and_rejects_invalid_values(): void
    {
        $filters = $this->service->normalizeFilters([
            'search' => '  '.str_repeat('a', 120).'  ',
            'type' => 'invalid_type',
            'priority' => WorkItemPriority::Urgent->value,
            'status' => 'unknown',
            'epic' => 'abc123',
            'assignee' => 'unassigned',
        ]);

        $this->assertSame(100, mb_strlen($filters['search']));
        $this->assertSame('', $filters['type']);
        $this->assertSame(WorkItemPriority::Urgent->value, $filters['priority']);
        $this->assertSame('', $filters['status']);
        $this->assertSame('', $filters['epic']);
        $this->assertSame('unassigned', $filters['assignee']);
        $this->assertTrue($this->service->hasActiveFilters($filters));

        $emptyFilters = $this->service->normalizeFilters([
            'epic' => 'none',
        ]);
        $this->assertSame('none', $emptyFilters['epic']);
        $this->assertTrue($this->service->hasActiveFilters($emptyFilters));

        $numericFilters = $this->service->normalizeFilters([
            'epic' => '42',
            'assignee' => '7',
            'type' => WorkItemType::Story->value,
            'status' => WorkItemStatus::Review->value,
        ]);
        $this->assertSame('42', $numericFilters['epic']);
        $this->assertSame('7', $numericFilters['assignee']);
        $this->assertSame(WorkItemType::Story->value, $numericFilters['type']);
        $this->assertSame(WorkItemStatus::Review->value, $numericFilters['status']);
    }

    public function test_backlog_orders_items_by_position_with_nulls_last_and_groups_by_epic(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'BLG',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $epicB = WorkItem::factory()->forProject($project)->epic()->create([
            'title' => 'Epic B',
            'backlog_position' => 2,
        ]);
        $epicA = WorkItem::factory()->forProject($project)->epic()->create([
            'title' => 'Epic A',
            'backlog_position' => 1,
        ]);
        $childNullPos = WorkItem::factory()->forProject($project)->story()->withParent($epicA)->create([
            'title' => 'Null Pos Story',
            'story_points' => 3,
            'backlog_position' => null,
        ]);
        $childFirst = WorkItem::factory()->forProject($project)->task()->withParent($epicA)->create([
            'title' => 'First Task',
            'story_points' => 5,
            'backlog_position' => 1,
        ]);
        $standalone = WorkItem::factory()->forProject($project)->bug()->create([
            'title' => 'Standalone Bug',
            'story_points' => 2,
            'backlog_position' => 1,
        ]);
        $sprintItem = WorkItem::factory()->forProject($project)->story()->withParent($epicA)->create([
            'title' => 'Already in Sprint',
            'story_points' => 8,
        ]);
        $sprintItem->forceFill(['sprint_id' => 99])->save();

        $result = $this->service->listBacklogForUser($pm, $project, $this->service->normalizeFilters([]));

        $this->assertSame(5, $result['totalBacklogCount']);
        $this->assertSame(5, $result['matchingCount']);
        $this->assertSame(2, $result['summary']['epics']);
        $this->assertSame(1, $result['summary']['stories']);
        $this->assertSame(1, $result['summary']['tasks']);
        $this->assertSame(1, $result['summary']['bugs']);
        $this->assertSame(10, $result['summary']['total_points']);

        $this->assertCount(2, $result['epicGroups']);
        $this->assertSame($epicA->id, $result['epicGroups'][0]['epic']->id);
        $this->assertSame($epicB->id, $result['epicGroups'][1]['epic']->id);

        $this->assertSame(
            [$childFirst->id, $childNullPos->id],
            $result['epicGroups'][0]['items']->pluck('id')->all()
        );
        $this->assertSame(2, $result['epicGroups'][0]['totalChildrenCount']);
        $this->assertSame(8, $result['epicGroups'][0]['totalPoints']);
        $this->assertSame([$standalone->id], $result['standaloneItems']->pluck('id')->all());
    }

    public function test_filtering_children_keeps_parent_epic_context_and_hides_unmatched_epics(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'FLT',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $epicWithMatch = WorkItem::factory()->forProject($project)->epic()->create([
            'title' => 'Matched Epic',
            'priority' => WorkItemPriority::Low,
        ]);
        $urgentChild = WorkItem::factory()->forProject($project)->story()->withParent($epicWithMatch)->create([
            'title' => 'Urgent Child',
            'priority' => WorkItemPriority::Urgent,
        ]);
        WorkItem::factory()->forProject($project)->task()->withParent($epicWithMatch)->create([
            'title' => 'Low Child',
            'priority' => WorkItemPriority::Low,
        ]);
        WorkItem::factory()->forProject($project)->epic()->create([
            'title' => 'Unmatched Epic',
            'priority' => WorkItemPriority::Low,
        ]);

        $result = $this->service->listBacklogForUser($pm, $project, $this->service->normalizeFilters([
            'priority' => WorkItemPriority::Urgent->value,
        ]));

        $this->assertSame(1, $result['matchingCount']);
        $this->assertCount(1, $result['epicGroups']);
        $this->assertSame($epicWithMatch->id, $result['epicGroups'][0]['epic']->id);
        $this->assertFalse($result['epicGroups'][0]['matchesEpicDirectly']);
        $this->assertSame(2, $result['epicGroups'][0]['totalChildrenCount']);
        $this->assertSame(1, $result['epicGroups'][0]['matchingChildrenCount']);
        $this->assertSame([$urgentChild->id], $result['epicGroups'][0]['items']->pluck('id')->all());
        $this->assertTrue($result['standaloneItems']->isEmpty());
    }
}
