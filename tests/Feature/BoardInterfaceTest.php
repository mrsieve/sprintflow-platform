<?php

namespace Tests\Feature;

use App\Enums\ProjectCriticality;
use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\BoardColumn;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\ProjectService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BoardInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_board_columns_schema_enforces_unique_constraints_and_cascades_on_project_delete(): void
    {
        $this->assertTrue(Schema::hasTable('board_columns'));
        $this->assertTrue(Schema::hasColumns('board_columns', [
            'id',
            'project_id',
            'name',
            'status',
            'position',
            'wip_limit',
            'created_at',
            'updated_at',
        ]));

        $project = Project::factory()->active()->create();

        BoardColumn::factory()
            ->forProject($project)
            ->status(WorkItemStatus::Todo)
            ->position(1)
            ->wipLimit(null)
            ->create();

        try {
            BoardColumn::factory()
                ->forProject($project)
                ->status(WorkItemStatus::Todo)
                ->position(2)
                ->create();
            $this->fail('Expected unique constraint violation for duplicate (project_id, status).');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        try {
            BoardColumn::factory()
                ->forProject($project)
                ->status(WorkItemStatus::InProgress)
                ->position(1)
                ->create();
            $this->fail('Expected unique constraint violation for duplicate (project_id, position).');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $project->delete();
        $this->assertDatabaseCount('board_columns', 0);
    }

    public function test_project_service_create_provisions_default_board_columns_with_approved_wip_limits(): void
    {
        $pm = User::factory()->projectManager()->create();

        $project = app(ProjectService::class)->create($pm, [
            'key' => 'KBN',
            'name' => 'Kanban Init Project',
            'objective' => 'Verify automatic board column creation.',
            'team_size' => 4,
            'duration_weeks' => 8,
            'criticality' => ProjectCriticality::Medium->value,
        ]);

        $columns = $project->boardColumns()->get();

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
    }

    public function test_legacy_project_without_columns_is_lazily_provisioned_on_board_visit(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'LEG',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $this->assertSame(0, $project->boardColumns()->count());

        $this->actingAs($pm)
            ->get(route('board.index', ['project' => 'LEG']))
            ->assertOk()
            ->assertSee('To Do')
            ->assertSee('In Progress')
            ->assertSee('Review')
            ->assertSee('Done');

        $columns = $project->boardColumns()->get();
        $this->assertCount(4, $columns);
        $this->assertSame([null, 5, 3, null], $columns->pluck('wip_limit')->all());
    }

    public function test_guests_and_inactive_users_cannot_access_board(): void
    {
        $this->get(route('board.index'))->assertRedirect(route('login'));

        $inactive = User::factory()->inactive()->admin()->create();
        $this->actingAs($inactive)
            ->get(route('board.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_board_sidebar_is_enabled_active_and_hides_sprints_for_lite_projects(): void
    {
        $pm = User::factory()->projectManager()->create();
        $liteProject = Project::factory()->lite()->active()->create([
            'key' => 'LIT',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $response = $this->actingAs($pm)->get(route('board.index', ['project' => $liteProject->key]));
        $response->assertOk();

        $items = collect($response->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => $group['items']);

        $boardItem = $items->firstWhere('key', 'board');
        $this->assertTrue($boardItem['enabled']);
        $this->assertTrue($boardItem['active']);
        $this->assertSame(route('board.index', ['project' => 'LIT']), $boardItem['url']);
        $this->assertNull($items->firstWhere('key', 'sprints'));
        $this->assertSame(4, $items->where('enabled', false)->count());

        $response->assertSee('aria-current="page"', false);
        $response->assertSee(route('board.index', ['project' => 'LIT']), false);
        $response->assertDontSee("\u{2014}");
        $response->assertDontSee("\u{2013}");
    }

    public function test_all_projects_board_scopes_strictly_by_role_and_ignores_unauthorized_project_key(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $projectA = Project::factory()->active()->create([
            'key' => 'PRJA',
            'name' => 'Alpha Board',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $projectA->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $projectA->id, 'user_id' => $qa->id]);

        $projectB = Project::factory()->active()->create([
            'key' => 'PRJB',
            'name' => 'Secret Beta',
        ]);

        $itemA = WorkItem::factory()->forProject($projectA)->story()->create(['title' => 'Alpha Visible Card']);
        $itemB = WorkItem::factory()->forProject($projectB)->story()->create(['title' => 'Beta Restricted Card']);

        // Admin sees both projects in default All Projects view.
        $this->actingAs($admin)->get(route('board.index'))
            ->assertOk()
            ->assertSee($itemA->title)
            ->assertSee($itemB->title)
            ->assertSee('PRJA')
            ->assertSee('PRJB');

        // Other roles see only authorized project cards and cannot probe unauthorized ?project= keys.
        foreach ([$pm, $po, $dev, $qa] as $roleUser) {
            $this->actingAs($roleUser)->get(route('board.index'))
                ->assertOk()
                ->assertSee($itemA->title)
                ->assertDontSee($itemB->title)
                ->assertDontSee('Secret Beta');

            $this->actingAs($roleUser)->get(route('board.index', ['project' => 'PRJB']))
                ->assertOk()
                ->assertSee($itemA->title)
                ->assertDontSee($itemB->title)
                ->assertDontSee('Secret Beta');
        }
    }

    public function test_board_renders_all_four_columns_types_read_only_blocked_badge_and_excludes_deleted_items(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create(['name' => 'Ethan Parker']);
        $project = Project::factory()->active()->create([
            'key' => 'BRD',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        $epic = WorkItem::factory()->forProject($project)->epic()->todo()->create([
            'title' => 'Platform Architecture',
            'priority' => WorkItemPriority::High,
            'story_points' => 8,
        ]);
        $story = WorkItem::factory()->forProject($project)->story()->inProgress()->withParent($epic)->assignedTo($dev)->create([
            'title' => 'Implement SSO flow',
            'priority' => WorkItemPriority::Urgent,
            'story_points' => 5,
            'estimated_minutes' => 150,
            'is_blocked' => true,
            'blocked_reason' => 'Waiting for identity provider credentials.',
            'blocked_owner_id' => $pm->id,
            'blocked_at' => now(),
        ]);
        $task = WorkItem::factory()->forProject($project)->task()->review()->create([
            'title' => 'Write API documentation',
            'priority' => WorkItemPriority::Medium,
            'story_points' => 3,
        ]);
        $bug = WorkItem::factory()->forProject($project)->bug()->done()->create([
            'title' => 'Fix login redirect loop',
            'priority' => WorkItemPriority::Low,
            'story_points' => 2,
        ]);
        $deleted = WorkItem::factory()->forProject($project)->task()->todo()->create([
            'title' => 'Soft Deleted Hidden Card',
        ]);
        $deleted->delete();

        $response = $this->actingAs($pm)->get(route('board.index', ['project' => 'BRD']));
        $response->assertOk()
            ->assertSee('To Do')
            ->assertSee('In Progress')
            ->assertSee('Review')
            ->assertSee('Done')
            ->assertSee($epic->item_key)
            ->assertSee('Platform Architecture')
            ->assertSee($story->item_key)
            ->assertSee('Implement SSO flow')
            ->assertSee('Ethan Parker')
            ->assertSee('2h 30m')
            ->assertSee('Blocked')
            ->assertSee('8 pt')
            ->assertSee('5 pt')
            ->assertSee('3 pt')
            ->assertSee('2 pt')
            ->assertSee('Unassigned')
            ->assertSee($task->item_key)
            ->assertSee($bug->item_key)
            ->assertDontSee('Soft Deleted Hidden Card')
            // No WIP limit warnings/enforcement UI in SF-205
            ->assertDontSee('WIP limit exceeded');

        // Kanban board cards stay compact and free of inline Block/Unblock action buttons
        // while the shared detail drawer hosts interactive controls (SF-209).
        $html = $response->getContent();
        $this->assertSame(
            1,
            preg_match('/<article[^>]*data-work-item-id="'.$story->id.'".*?<\/article>/s', $html, $cardMatch)
        );
        $this->assertStringNotContainsString('Unblock', $cardMatch[0]);
        $this->assertStringNotContainsString('Block Item', $cardMatch[0]);
        $this->assertStringNotContainsString('Edit Block', $cardMatch[0]);

        $columns = collect($response->viewData('columns'))->keyBy(
            static fn (array $column): string => $column['status']->value
        );

        $this->assertSame([$epic->id], $columns['todo']['items']->pluck('id')->all());
        $this->assertSame([$story->id], $columns['in_progress']['items']->pluck('id')->all());
        $this->assertSame([$task->id], $columns['review']['items']->pluck('id')->all());
        $this->assertSame([$bug->id], $columns['done']['items']->pluck('id')->all());

        $this->assertSame(1, $columns['todo']['count']);
        $this->assertSame(8, $columns['todo']['total_points']);
        $this->assertSame(1, $columns['in_progress']['count']);
        $this->assertSame(5, $columns['in_progress']['total_points']);
        $this->assertSame(1, $columns['review']['count']);
        $this->assertSame(3, $columns['review']['total_points']);
        $this->assertSame(1, $columns['done']['count']);
        $this->assertSame(2, $columns['done']['total_points']);
    }

    public function test_board_search_and_filters_escape_wildcards_and_prevent_cross_project_epic_leaks(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->active()->create([
            'key' => 'FLT',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        $epic = WorkItem::factory()->forProject($project)->epic()->todo()->create(['title' => 'Checkout Epic']);
        $target = WorkItem::factory()->forProject($project)->story()->inProgress()->withParent($epic)->assignedTo($dev)->create([
            'title' => 'Apply 100% secure_card! check',
            'priority' => WorkItemPriority::Urgent,
        ]);
        $standalone = WorkItem::factory()->forProject($project)->task()->todo()->create([
            'title' => 'Routine maintenance task',
            'priority' => WorkItemPriority::Low,
        ]);

        // Literal %, _, and ! search
        $searchResponse = $this->actingAs($pm)->get(route('board.index', [
            'project' => 'FLT',
            'search' => '100% secure_card!',
        ]));
        $searchResponse->assertOk()
            ->assertSee($target->title)
            ->assertDontSee($standalone->title)
            ->assertSee('0/2');

        // Type filter
        $this->actingAs($pm)->get(route('board.index', [
            'project' => 'FLT',
            'type' => WorkItemType::Epic->value,
        ]))
            ->assertOk()
            ->assertSee('Checkout Epic')
            ->assertDontSee($target->title)
            ->assertDontSee($standalone->title);

        // Epic = none (standalone only)
        $standaloneResponse = $this->actingAs($pm)->get(route('board.index', [
            'project' => 'FLT',
            'epic' => 'none',
        ]));
        $standaloneResponse->assertOk()
            ->assertSee($standalone->title)
            ->assertDontSee($target->title);

        $standaloneIds = collect($standaloneResponse->viewData('columns'))
            ->flatMap(static fn (array $column) => $column['items']->pluck('id'))
            ->all();
        $this->assertSame([$standalone->id], $standaloneIds);

        // Combined assignee + priority
        $this->actingAs($pm)->get(route('board.index', [
            'project' => 'FLT',
            'assignee' => (string) $dev->id,
            'priority' => WorkItemPriority::Urgent->value,
        ]))
            ->assertOk()
            ->assertSee($target->title)
            ->assertDontSee($standalone->title);

        // No matches empty state
        $this->actingAs($pm)->get(route('board.index', [
            'project' => 'FLT',
            'search' => 'nonexistent_board_term',
        ]))
            ->assertOk()
            ->assertSee('No matching board items');

        // Cross-project Epic filter ID does not leak items
        $otherProject = Project::factory()->active()->create(['key' => 'OTH']);
        $otherEpic = WorkItem::factory()->forProject($otherProject)->epic()->create(['title' => 'Foreign Secret Epic']);

        $this->actingAs($pm)->get(route('board.index', [
            'project' => 'FLT',
            'epic' => (string) $otherEpic->id,
        ]))
            ->assertOk()
            ->assertSee('No matching board items')
            ->assertDontSee('Foreign Secret Epic');
    }

    public function test_board_empty_states_xss_escaping_and_shared_drawer_endpoint(): void
    {
        $dev = User::factory()->developer()->create();

        // No accessible projects
        $this->actingAs($dev)->get(route('board.index'))
            ->assertOk()
            ->assertSee('No accessible projects');

        // Accessible project with no items
        $project = Project::factory()->active()->create(['key' => 'EMP']);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        $this->actingAs($dev)->get(route('board.index', ['project' => 'EMP']))
            ->assertOk()
            ->assertSee('Board is empty');

        // Item with XSS payload escapes cleanly and links to shared detail drawer endpoint
        $item = WorkItem::factory()->forProject($project)->story()->todo()->create([
            'title' => '<script>alert("board-xss")</script> Safe Card',
        ]);

        $detailUrl = route('projects.work-items.detail', [$project, $item]);
        $escapedDetailUrl = str_replace('/', '\\/', $detailUrl);

        $response = $this->actingAs($dev)->get(route('board.index', ['project' => 'EMP']));
        $response->assertOk()
            ->assertDontSee('<script>alert("board-xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;board-xss&quot;)&lt;/script&gt;', false)
            ->assertSee('No items in In Progress')
            ->assertSee('No items in Review')
            ->assertSee('No items in Done')
            ->assertSee($escapedDetailUrl, false);

        // Verify the shared detail drawer JSON endpoint works for authorized board users.
        $this->actingAs($dev)->getJson($detailUrl)
            ->assertOk()
            ->assertJsonPath('item_key', $item->item_key)
            ->assertJsonPath('project.key', 'EMP');
    }

    public function test_project_detail_and_board_header_links_render_correctly(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->active()->create([
            'key' => 'NAV',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $this->actingAs($pm)->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee(route('board.index', ['project' => 'NAV']), false);

        $this->actingAs($pm)->get(route('board.index', ['project' => 'NAV']))
            ->assertOk()
            ->assertSee(route('projects.show', $project), false)
            ->assertSee(route('backlog.index', ['project' => 'NAV']), false)
            ->assertSee(route('projects.work-items.create', $project), false);
    }
}
