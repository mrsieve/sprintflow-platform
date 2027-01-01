<?php

namespace Tests\Feature;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Models\BoardColumn;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\BoardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BoardWipLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_wip_limit_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_single_project_board_displays_default_wip_limits_and_configuration_button_by_role(): void
    {
        $admin = User::factory()->admin()->create();
        $managingPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $project = Project::factory()->lite()->active()->create([
            'key' => 'WIP',
            'manager_id' => $managingPm->id,
            'product_owner_id' => $po->id,
            'created_by' => $managingPm->id,
        ]);

        foreach ([$otherPm, $dev, $qa] as $member) {
            ProjectMember::factory()->create([
                'project_id' => $project->id,
                'user_id' => $member->id,
            ]);
        }

        WorkItem::factory()->forProject($project)->inProgress()->count(2)->create();
        WorkItem::factory()->forProject($project)->review()->count(1)->create();

        // Admin and managing PM see default WIP badges and configuration modal trigger.
        foreach ([$admin, $managingPm] as $manager) {
            $response = $this->actingAs($manager)->get(route('board.index', ['project' => 'WIP']));
            $response->assertOk()
                ->assertSee('Unlimited')
                ->assertSee('WIP 2/5')
                ->assertSee('WIP 1/3')
                ->assertSee('data-wip-settings-trigger', false)
                ->assertSee('Configure WIP Limits')
                ->assertDontSee("\u{2014}")
                ->assertDontSee("\u{2013}");

            // Confirm Lite sprint hiding remains intact.
            $items = collect($response->viewData('navigationGroups'))
                ->flatMap(fn (array $group) => $group['items']);
            $this->assertNull($items->firstWhere('key', 'sprints'));
        }

        // Other PM (member), PO, Dev, and QA see WIP badges but no configuration trigger.
        foreach ([$otherPm, $po, $dev, $qa] as $viewer) {
            $this->actingAs($viewer)->get(route('board.index', ['project' => 'WIP']))
                ->assertOk()
                ->assertSee('Unlimited')
                ->assertSee('WIP 2/5')
                ->assertSee('WIP 1/3')
                ->assertDontSee('data-wip-settings-trigger', false)
                ->assertDontSee('Configure WIP Limits');
        }
    }

    public function test_update_wip_limits_enforces_authorization_and_project_isolation(): void
    {
        $admin = User::factory()->admin()->create();
        $managingPm = User::factory()->projectManager()->create();
        $creatorButNotManagerPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $inactiveAdmin = User::factory()->inactive()->admin()->create();

        $projectA = Project::factory()->active()->create([
            'key' => 'WIPA',
            'manager_id' => $managingPm->id,
            'product_owner_id' => $po->id,
            'created_by' => $creatorButNotManagerPm->id,
        ]);
        $projectB = Project::factory()->active()->create(['key' => 'WIPB']);

        foreach ([$dev, $qa] as $member) {
            ProjectMember::factory()->create([
                'project_id' => $projectA->id,
                'user_id' => $member->id,
            ]);
        }

        app(BoardService::class)->ensureDefaultColumns($projectA);
        app(BoardService::class)->ensureDefaultColumns($projectB);

        $payload = [
            'wip_limits' => [
                'todo' => 8,
                'in_progress' => 4,
                'review' => 2,
                'done' => null,
            ],
        ];

        // Guest blocked.
        $this->patchJson(route('projects.board.wip-limits.update', $projectA), $payload)
            ->assertUnauthorized();
        $this->patch(route('projects.board.wip-limits.update', $projectA), $payload)
            ->assertRedirect(route('login'));

        // Inactive admin logged out and rejected.
        $this->actingAs($inactiveAdmin)
            ->patchJson(route('projects.board.wip-limits.update', $projectA), $payload)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Non-managing PM, PO, Dev, QA forbidden.
        foreach ([$creatorButNotManagerPm, $po, $dev, $qa] as $deniedUser) {
            $this->actingAs($deniedUser)
                ->patchJson(route('projects.board.wip-limits.update', $projectA), $payload)
                ->assertForbidden();
        }

        // Managing PM succeeds via form redirect.
        $this->actingAs($managingPm)
            ->patch(route('projects.board.wip-limits.update', $projectA), $payload)
            ->assertRedirect(route('board.index', ['project' => 'WIPA']))
            ->assertSessionHas('success', 'WIP limits updated for WIPA.');

        // Admin succeeds via JSON and clears limits to unlimited.
        $this->actingAs($admin)
            ->patchJson(route('projects.board.wip-limits.update', $projectA), [
                'wip_limits' => [
                    'todo' => '',
                    'in_progress' => '6',
                    'review' => '1',
                    'done' => '',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('message', 'WIP limits updated for WIPA.');

        $columnsA = $projectA->boardColumns()->get()->keyBy(static fn (BoardColumn $c): string => $c->status->value);
        $this->assertNull($columnsA['todo']->wip_limit);
        $this->assertSame(6, $columnsA['in_progress']->wip_limit);
        $this->assertSame(1, $columnsA['review']->wip_limit);
        $this->assertNull($columnsA['done']->wip_limit);

        // Project B remains completely untouched at defaults.
        $columnsB = $projectB->boardColumns()->get()->keyBy(static fn (BoardColumn $c): string => $c->status->value);
        $this->assertNull($columnsB['todo']->wip_limit);
        $this->assertSame(5, $columnsB['in_progress']->wip_limit);
        $this->assertSame(3, $columnsB['review']->wip_limit);
        $this->assertNull($columnsB['done']->wip_limit);
    }

    public function test_update_wip_limits_validates_bounds_types_and_column_keys(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'VLD',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        // Zero, negative, over max, non-integer, decimal rejected.
        $invalidCases = [
            ['todo' => 0, 'in_progress' => 5, 'review' => 3, 'done' => null],
            ['todo' => null, 'in_progress' => -2, 'review' => 3, 'done' => null],
            ['todo' => null, 'in_progress' => 1000, 'review' => 3, 'done' => null],
            ['todo' => 'abc', 'in_progress' => 5, 'review' => 3, 'done' => null],
            ['todo' => null, 'in_progress' => 2.5, 'review' => 3, 'done' => null],
            // Missing key
            ['todo' => null, 'in_progress' => 5, 'review' => 3],
            // Unexpected forged column key
            ['todo' => null, 'in_progress' => 5, 'review' => 3, 'done' => null, 'archived' => 4],
        ];

        foreach ($invalidCases as $wipLimits) {
            $this->actingAs($pm)
                ->patchJson(route('projects.board.wip-limits.update', $project), [
                    'wip_limits' => $wipLimits,
                ])
                ->assertStatus(422);
        }

        // Form redirect stores errors in named wipLimits error bag.
        $this->actingAs($pm)
            ->from(route('board.index', ['project' => 'VLD']))
            ->patch(route('projects.board.wip-limits.update', $project), [
                'wip_limits' => [
                    'todo' => 0,
                    'in_progress' => 5,
                    'review' => 3,
                    'done' => null,
                ],
            ])
            ->assertRedirect(route('board.index', ['project' => 'VLD']))
            ->assertSessionHasErrors(['wip_limits.todo'], null, 'wipLimits');

        // Boundary values 1 and 999 succeed.
        $this->actingAs($pm)
            ->patchJson(route('projects.board.wip-limits.update', $project), [
                'wip_limits' => [
                    'todo' => 1,
                    'in_progress' => 999,
                    'review' => 3,
                    'done' => null,
                ],
            ])
            ->assertOk();

        $this->assertSame(
            [1, 999, 3, null],
            $project->boardColumns()->pluck('wip_limit')->all()
        );
    }

    public function test_board_highlights_at_limit_and_exceeded_columns_even_when_filtered(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'FLT',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        // In Progress: 5 items (default limit 5) -> at_limit (amber).
        WorkItem::factory()->forProject($project)->inProgress()->count(5)->create([
            'priority' => WorkItemPriority::Low,
        ]);
        // Review: 4 items (default limit 3) -> exceeded (red).
        WorkItem::factory()->forProject($project)->review()->count(3)->create([
            'priority' => WorkItemPriority::Low,
        ]);
        WorkItem::factory()->forProject($project)->review()->create([
            'priority' => WorkItemPriority::Urgent,
        ]);

        // Unfiltered view shows both states clearly.
        $unfiltered = $this->actingAs($pm)->get(route('board.index', ['project' => 'FLT']));
        $unfiltered->assertOk()
            ->assertSee('data-wip-state="at_limit"', false)
            ->assertSee('WIP 5/5 (At limit)')
            ->assertSee('data-wip-state="exceeded"', false)
            ->assertSee('WIP 4/3 (Over limit)')
            ->assertSee('WIP limit exceeded (4/3). Card movement remains allowed.')
            ->assertSee('Review (4/3)');

        // Filtered view showing only 1 Urgent Review item still reports 1/4 count and 4/3 exceeded WIP.
        $filtered = $this->actingAs($pm)->get(route('board.index', [
            'project' => 'FLT',
            'priority' => WorkItemPriority::Urgent->value,
        ]));
        $filtered->assertOk()
            ->assertSee('1/4')
            ->assertSee('data-wip-state="exceeded"', false)
            ->assertSee('WIP 4/3 (Over limit)')
            ->assertSee('WIP limit exceeded (4/3). Card movement remains allowed.')
            ->assertSee('Review (4/3)');

        // Search returning zero cards still renders the board-level WIP breach banner.
        $emptySearch = $this->actingAs($pm)->get(route('board.index', [
            'project' => 'FLT',
            'search' => 'no-such-item-anywhere',
        ]));
        $emptySearch->assertOk()
            ->assertSee('No matching board items')
            ->assertSee('WIP limit exceeded:')
            ->assertSee('Review (4/3)');
    }

    public function test_all_projects_view_does_not_aggregate_limits_and_shows_authorized_project_alerts(): void
    {
        $pm = User::factory()->projectManager()->create();
        $projectA = Project::factory()->active()->create([
            'key' => 'ALR1',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $projectB = Project::factory()->active()->create([
            'key' => 'ALR2',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $secretProject = Project::factory()->active()->create(['key' => 'SEC9']);

        // Project A and B each have 3 In Progress (total 6 > default 5, neither exceeds its own limit of 5).
        WorkItem::factory()->forProject($projectA)->inProgress()->count(3)->create();
        WorkItem::factory()->forProject($projectB)->inProgress()->count(3)->create();

        // Project A Review has 4 items (limit 3) -> exceeded alert for ALR1.
        WorkItem::factory()->forProject($projectA)->review()->count(4)->create();

        // Secret project Review has 5 items (limit 3) -> must never appear for PM.
        WorkItem::factory()->forProject($secretProject)->review()->count(5)->create();

        $response = $this->actingAs($pm)->get(route('board.index'));
        $response->assertOk()
            ->assertDontSee('data-wip-settings-trigger', false)
            ->assertDontSee('data-wip-state="exceeded"', false)
            ->assertSee('data-wip-state="none"', false)
            ->assertSee('WIP limits are exceeded in the following projects:')
            ->assertSee('ALR1')
            ->assertSee('Review (4/3)')
            ->assertSee(route('board.index', ['project' => 'ALR1']), false)
            ->assertDontSee('In Progress (6/5)')
            ->assertDontSee('SEC9');
    }

    public function test_non_blocking_transition_endpoint_returns_wip_warning_and_preserves_history(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'TRW',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        // Fill Review to default limit (3).
        $existingReview = WorkItem::factory()->forProject($project)->review()->count(3)->create();
        $moving = WorkItem::factory()->forProject($project)->inProgress()->create();

        // Moving 4th item into Review succeeds (200 OK) with non-blocking WIP warning.
        $response = $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $moving]), [
                'from_status' => WorkItemStatus::InProgress->value,
                'to_status' => WorkItemStatus::Review->value,
                'position' => 0,
            ]);

        $response->assertOk()
            ->assertJsonPath('status_changed', true)
            ->assertJsonPath('wip.review.state', 'exceeded')
            ->assertJsonPath('wip.review.count', 4)
            ->assertJsonPath('wip.review.limit', 3)
            ->assertJsonPath('wip_warning.message', 'Review exceeds its WIP limit (4/3).')
            ->assertJsonPath('exceeded_columns.0.status', 'review')
            ->assertJsonPath(
                'message',
                "Moved {$moving->item_key} to Review. Warning: Review exceeds its WIP limit (4/3)."
            );

        $this->assertSame(WorkItemStatus::Review, $moving->fresh()->status);
        $this->assertDatabaseCount('status_histories', 1);

        // Same-column reorder in exceeded column returns no wip_warning and no extra history.
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $existingReview->first()]), [
                'from_status' => WorkItemStatus::Review->value,
                'to_status' => WorkItemStatus::Review->value,
                'position' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('wip_warning', null)
            ->assertJsonPath('wip.review.state', 'exceeded');

        $this->assertDatabaseCount('status_histories', 1);
    }

    public function test_wip_modal_renders_reactive_unfiltered_counts_and_transition_payload_matches_reproduction(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'ECP',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        // Reproduce scenario: Review has 1 item (ECP-1), In Progress has 0 items, Todo has 2 items.
        WorkItem::factory()->forProject($project)->todo()->count(2)->create([
            'priority' => WorkItemPriority::Low,
        ]);
        $reviewItem = WorkItem::factory()->forProject($project)->review()->create([
            'priority' => WorkItemPriority::Urgent,
        ]);

        // Filtered board view (Urgent only) must still seed modal with FULL unfiltered column totals
        // and correct singular/plural labels.
        $filteredView = $this->actingAs($pm)->get(route('board.index', [
            'project' => 'ECP',
            'priority' => WorkItemPriority::Urgent->value,
        ]));

        $filteredView->assertOk()
            ->assertSee('data-wip-modal-count="todo"', false)
            ->assertSee('data-wip-modal-count="in_progress"', false)
            ->assertSee('data-wip-modal-count="review"', false)
            ->assertSee('data-wip-modal-count="done"', false)
            ->assertSee('board-wip-counts-updated.window', false)
            ->assertSee('data-wip-modal-count-unit="review"', false)
            ->assertSeeInOrder([
                'data-wip-modal-count="todo"',
                '>2</span>',
                '>items</span>',
                'data-wip-modal-count="in_progress"',
                '>0</span>',
                '>items</span>',
                'data-wip-modal-count="review"',
                '>1</span>',
                '>item</span>',
                'data-wip-modal-count="done"',
                '>0</span>',
                '>items</span>',
            ], false);

        // Move Review item to In Progress -> response returns authoritative unfiltered totals for sync.
        $moveResponse = $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $reviewItem]), [
                'from_status' => WorkItemStatus::Review->value,
                'to_status' => WorkItemStatus::InProgress->value,
                'position' => 0,
            ]);

        $moveResponse->assertOk()
            ->assertJsonPath('summary.todo', 2)
            ->assertJsonPath('summary.in_progress', 1)
            ->assertJsonPath('summary.review', 0)
            ->assertJsonPath('summary.done', 0)
            ->assertJsonPath('wip.todo.count', 2)
            ->assertJsonPath('wip.in_progress.count', 1)
            ->assertJsonPath('wip.review.count', 0)
            ->assertJsonPath('wip.done.count', 0)
            ->assertJsonPath('wip.in_progress.limit', 5)
            ->assertJsonPath('wip.review.limit', 3);

        // Configured WIP limits remain unchanged.
        $columns = $project->boardColumns()->get()->keyBy(static fn (BoardColumn $c): string => $c->status->value);
        $this->assertNull($columns['todo']->wip_limit);
        $this->assertSame(5, $columns['in_progress']->wip_limit);
        $this->assertSame(3, $columns['review']->wip_limit);
        $this->assertNull($columns['done']->wip_limit);

        // Stale transition fails (409) without altering board counts or configured limits.
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $reviewItem]), [
                'from_status' => WorkItemStatus::Review->value,
                'to_status' => WorkItemStatus::Done->value,
                'position' => 0,
            ])
            ->assertStatus(409);

        $afterRefresh = $this->actingAs($pm)->get(route('board.index', ['project' => 'ECP']));
        $afterRefresh->assertOk()
            ->assertSeeInOrder([
                'data-wip-modal-count="in_progress"',
                '>1</span>',
                '>item</span>',
                'data-wip-modal-count="review"',
                '>0</span>',
                '>items</span>',
            ], false);
    }
}
