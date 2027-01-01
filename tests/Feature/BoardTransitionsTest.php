<?php

namespace Tests\Feature;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BoardTransitionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_transition_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_status_histories_schema_constraints_soft_delete_retention_and_project_cascade(): void
    {
        $this->assertTrue(Schema::hasTable('status_histories'));
        $this->assertTrue(Schema::hasColumns('status_histories', [
            'id',
            'work_item_id',
            'from_status',
            'to_status',
            'changed_by',
            'changed_at',
            'created_at',
            'updated_at',
        ]));

        $indexes = collect(Schema::getIndexes('status_histories'));
        $this->assertTrue($indexes->contains(
            static fn (array $index): bool => $index['columns'] === ['work_item_id', 'changed_at']
        ));

        $user = User::factory()->developer()->create();
        $project = Project::factory()->active()->create();
        $item = WorkItem::factory()->forProject($project)->todo()->create();
        $history = StatusHistory::factory()
            ->forWorkItem($item)
            ->changedBy($user)
            ->transition(WorkItemStatus::Todo, WorkItemStatus::InProgress)
            ->create();

        // Soft deleting a work item must preserve its status history.
        $item->delete();
        $this->assertDatabaseHas('status_histories', ['id' => $history->id]);

        // Deleting the project cascades hard deletion of work items and histories.
        $project->delete();
        $this->assertDatabaseMissing('status_histories', ['id' => $history->id]);
    }

    public function test_guests_and_inactive_users_cannot_transition_board_items(): void
    {
        $project = Project::factory()->active()->create(['key' => 'AUT']);
        $item = WorkItem::factory()->forProject($project)->todo()->create();

        $this->patchJson(route('projects.work-items.transition', [$project, $item]), [
            'to_status' => WorkItemStatus::InProgress->value,
        ])->assertUnauthorized();

        $this->patch(route('projects.work-items.transition', [$project, $item]), [
            'to_status' => WorkItemStatus::InProgress->value,
        ])->assertRedirect(route('login'));

        $inactiveAdmin = User::factory()->inactive()->admin()->create();
        $this->actingAs($inactiveAdmin)
            ->patchJson(route('projects.work-items.transition', [$project, $item]), [
                'to_status' => WorkItemStatus::InProgress->value,
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertSame(WorkItemStatus::Todo, $item->fresh()->status);
    }

    public function test_transition_authorization_follows_work_item_update_policy(): void
    {
        $admin = User::factory()->admin()->create();
        $managingPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $assignedPo = User::factory()->productOwner()->create();
        $otherPo = User::factory()->productOwner()->create();
        $assignedDev = User::factory()->developer()->create();
        $unassignedDev = User::factory()->developer()->create();
        $reporterQa = User::factory()->qa()->create();
        $otherQa = User::factory()->qa()->create();
        $outsider = User::factory()->developer()->create();

        $project = Project::factory()->active()->create([
            'key' => 'ACL',
            'manager_id' => $managingPm->id,
            'product_owner_id' => $assignedPo->id,
            'created_by' => $managingPm->id,
        ]);

        foreach ([$otherPm, $otherPo, $assignedDev, $unassignedDev, $reporterQa, $otherQa] as $member) {
            ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $member->id]);
        }

        $item = WorkItem::factory()->forProject($project)->todo()->assignedTo($assignedDev)->create([
            'reporter_id' => $reporterQa->id,
        ]);

        $allowedSequence = [
            [$admin, WorkItemStatus::InProgress],
            [$managingPm, WorkItemStatus::Review],
            [$assignedPo, WorkItemStatus::InProgress],
            [$assignedDev, WorkItemStatus::Review],
            [$reporterQa, WorkItemStatus::Done],
        ];

        foreach ($allowedSequence as [$allowedUser, $targetStatus]) {
            $this->actingAs($allowedUser)
                ->patchJson(route('projects.work-items.transition', [$project, $item]), [
                    'to_status' => $targetStatus->value,
                ])
                ->assertOk()
                ->assertJsonPath('status_changed', true)
                ->assertJsonPath('item.status.value', $targetStatus->value);
        }

        foreach ([$otherPm, $otherPo, $unassignedDev, $otherQa, $outsider] as $deniedUser) {
            $this->actingAs($deniedUser)
                ->patchJson(route('projects.work-items.transition', [$project, $item]), [
                    'to_status' => WorkItemStatus::Todo->value,
                ])
                ->assertForbidden();
        }

        $this->assertSame(WorkItemStatus::Done, $item->fresh()->status);
        $this->assertDatabaseCount('status_histories', 5);
    }

    public function test_cross_project_transition_and_forged_fields_are_rejected_or_ignored(): void
    {
        $admin = User::factory()->admin()->create();
        $otherUser = User::factory()->developer()->create();
        $projectA = Project::factory()->active()->create(['key' => 'PRJA']);
        $projectB = Project::factory()->active()->create(['key' => 'PRJB']);
        $itemA = WorkItem::factory()->forProject($projectA)->todo()->create();
        $itemB = WorkItem::factory()->forProject($projectB)->todo()->create();

        // Cross-project route binding returns 404.
        $this->actingAs($admin)
            ->patchJson(route('projects.work-items.transition', [$projectA, $itemB]), [
                'to_status' => WorkItemStatus::InProgress->value,
            ])
            ->assertNotFound();

        $this->assertSame(WorkItemStatus::Todo, $itemB->fresh()->status);
        $this->assertDatabaseCount('status_histories', 0);

        // Forged audit and lifecycle attributes are ignored.
        $response = $this->actingAs($admin)
            ->patchJson(route('projects.work-items.transition', [$projectA, $itemA]), [
                'to_status' => WorkItemStatus::InProgress->value,
                'changed_by' => $otherUser->id,
                'started_at' => '2020-01-01 00:00:00',
                'done_at' => '2020-01-02 00:00:00',
                'reopened_count' => 99,
                'project_id' => $projectB->id,
            ]);

        $response->assertOk()
            ->assertJsonPath('history.changed_by', $admin->name);

        $fresh = $itemA->fresh();
        $this->assertSame($projectA->id, $fresh->project_id);
        $this->assertSame(0, $fresh->reopened_count);
        $this->assertNull($fresh->done_at);
        $this->assertNotSame('2020-01-01 00:00:00', $fresh->started_at?->format('Y-m-d H:i:s'));

        $this->assertDatabaseHas('status_histories', [
            'work_item_id' => $itemA->id,
            'changed_by' => $admin->id,
        ]);
    }

    public function test_invalid_payload_validation_and_stale_status_conflict_responses(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'VAL',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $item = WorkItem::factory()->forProject($project)->review()->create();

        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $item]), [
                'to_status' => 'invalid_status',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('to_status');

        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $item]), [
                'to_status' => WorkItemStatus::Done->value,
                'position' => -3,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('position');

        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $item]), [
                'from_status' => WorkItemStatus::Todo->value,
                'to_status' => WorkItemStatus::Done->value,
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', "Work item {$item->item_key} was already moved to Review. Refresh the board and try again.");

        $this->assertSame(WorkItemStatus::Review, $item->fresh()->status);
        $this->assertDatabaseCount('status_histories', 0);
    }

    public function test_transition_persists_status_order_lifecycle_timestamps_and_reopen_count_across_board_refresh(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'KBN',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $first = WorkItem::factory()->forProject($project)->todo()->create([
            'title' => 'First Story',
            'story_points' => 3,
        ]);
        $second = WorkItem::factory()->forProject($project)->todo()->create([
            'title' => 'Second Story',
            'story_points' => 5,
        ]);

        // Move second into empty In Progress column.
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $second]), [
                'from_status' => WorkItemStatus::Todo->value,
                'to_status' => WorkItemStatus::InProgress->value,
                'position' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('message', "Moved {$second->item_key} to In Progress.")
            ->assertJsonPath('summary.todo', 1)
            ->assertJsonPath('summary.in_progress', 1)
            ->assertJsonPath('summary.column_points.todo', 3)
            ->assertJsonPath('summary.column_points.in_progress', 5);

        // Move first into In Progress above second.
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $first]), [
                'from_status' => WorkItemStatus::Todo->value,
                'to_status' => WorkItemStatus::InProgress->value,
                'position' => 0,
            ])
            ->assertOk();

        // Same-column reorder: move second back above first (no extra history).
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $second]), [
                'from_status' => WorkItemStatus::InProgress->value,
                'to_status' => WorkItemStatus::InProgress->value,
                'position' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('changed', true)
            ->assertJsonPath('status_changed', false)
            ->assertJsonPath('history', null);

        // Move second to Done then reopen to Review.
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $second]), [
                'to_status' => WorkItemStatus::Done->value,
            ])
            ->assertOk();

        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $second]), [
                'to_status' => WorkItemStatus::Review->value,
            ])
            ->assertOk()
            ->assertJsonPath('item.reopened_count', 1)
            ->assertJsonPath('item.done_at', null);

        // Reorder in-progress? Verify refreshed /board reflects exact columns, counts, and reopened badge.
        $response = $this->actingAs($pm)->get(route('board.index', ['project' => 'KBN']));
        $response->assertOk()
            ->assertSee('Reopened 1x')
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2013}");

        $columns = collect($response->viewData('columns'))->keyBy(
            static fn (array $column): string => $column['status']->value
        );

        $this->assertSame([], $columns['todo']['items']->pluck('id')->all());
        $this->assertSame([$first->id], $columns['in_progress']['items']->pluck('id')->all());
        $this->assertSame([$second->id], $columns['review']['items']->pluck('id')->all());
        $this->assertSame([], $columns['done']['items']->pluck('id')->all());

        // 4 real status transitions occurred (second->IP, first->IP, second->Done, second->Review).
        $this->assertDatabaseCount('status_histories', 4);
    }

    public function test_detail_drawer_json_exposes_status_history_lifecycle_fields_and_escapes_xss(): void
    {
        $pm = User::factory()->projectManager()->create(['name' => 'Daniel Wilson']);
        $dev = User::factory()->developer()->create(['name' => 'Ethan Parker']);
        $project = Project::factory()->active()->create([
            'key' => 'DRW',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        $item = WorkItem::factory()->forProject($project)->todo()->create([
            'title' => '<script>alert("history-xss")</script> Safe Title',
        ]);

        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.transition', [$project, $item]), [
                'to_status' => WorkItemStatus::InProgress->value,
            ])
            ->assertOk();

        // Authorized PM receives can_transition = true and transition URL.
        $pmDetail = $this->actingAs($pm)
            ->getJson(route('projects.work-items.detail', [$project, $item]));

        $pmDetail->assertOk()
            ->assertJsonPath('permissions.can_transition', true)
            ->assertJsonPath('urls.transition', route('projects.work-items.transition', [$project, $item]))
            ->assertJsonPath('status_history.0.from_status.value', WorkItemStatus::Todo->value)
            ->assertJsonPath('status_history.0.to_status.value', WorkItemStatus::InProgress->value)
            ->assertJsonPath('status_history.0.changed_by', 'Daniel Wilson')
            ->assertJsonCount(4, 'status_options');

        $this->assertNotNull($pmDetail->json('started_at'));

        // Unassigned non-reporter Dev receives can_transition = false but can still view history.
        $devDetail = $this->actingAs($dev)
            ->getJson(route('projects.work-items.detail', [$project, $item]));

        $devDetail->assertOk()
            ->assertJsonPath('permissions.can_transition', false)
            ->assertJsonPath('status_history.0.changed_by', 'Daniel Wilson');

        // HTML board view escapes title cleanly.
        $this->actingAs($pm)->get(route('board.index', ['project' => 'DRW']))
            ->assertOk()
            ->assertDontSee('<script>alert("history-xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;history-xss&quot;)&lt;/script&gt;', false);
    }

    public function test_board_view_controls_drag_handles_notices_and_lite_sprint_hiding(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $liteProject = Project::factory()->lite()->active()->create([
            'key' => 'LIT',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $liteProject->id, 'user_id' => $dev->id]);

        $assignedToDev = WorkItem::factory()->forProject($liteProject)->todo()->assignedTo($dev)->create([
            'title' => 'Dev Owned Card',
            'priority' => WorkItemPriority::High,
        ]);
        $otherCard = WorkItem::factory()->forProject($liteProject)->todo()->create([
            'title' => 'Lead Only Card',
            'priority' => WorkItemPriority::Low,
        ]);

        // Unfiltered single-project view for PM enables drag handles on both cards.
        $pmView = $this->actingAs($pm)->get(route('board.index', ['project' => 'LIT']));
        $pmView->assertOk()
            ->assertSee('data-board-drag-root', false)
            ->assertSee('data-board-drag-handle', false)
            ->assertSee('data-board-column-list="todo"', false)
            ->assertSee('data-board-column-list="in_progress"', false)
            ->assertSee('data-board-column-list="review"', false)
            ->assertSee('data-board-column-list="done"', false)
            ->assertDontSee('Select a specific project to move or reorder board cards.')
            ->assertDontSee('Clear search and filters to drag and reorder board cards.');

        $items = collect($pmView->viewData('navigationGroups'))->flatMap(fn (array $group) => $group['items']);
        $this->assertNull($items->firstWhere('key', 'sprints'));

        // Developer gets drag handle ONLY on their assigned card.
        $devView = $this->actingAs($dev)->get(route('board.index', ['project' => 'LIT']));
        $devView->assertOk()
            ->assertSee('data-board-drag-root', false)
            ->assertSee('Move '.$assignedToDev->item_key, false)
            ->assertDontSee('Move '.$otherCard->item_key, false);

        // All Projects view disables drag with inline notice.
        $this->actingAs($pm)->get(route('board.index'))
            ->assertOk()
            ->assertSee('Select a specific project to move or reorder board cards.')
            ->assertDontSee('data-board-drag-root', false)
            ->assertDontSee('data-board-drag-handle', false);

        // Filtered single-project view disables drag with inline notice and Reset Filters link.
        $this->actingAs($pm)->get(route('board.index', [
            'project' => 'LIT',
            'priority' => WorkItemPriority::High->value,
        ]))
            ->assertOk()
            ->assertSee('Clear search and filters to drag and reorder board cards.')
            ->assertSee('Reset Filters')
            ->assertDontSee('data-board-drag-root', false)
            ->assertDontSee('data-board-drag-handle', false);
    }

    public function test_work_item_show_page_renders_lifecycle_timestamps_and_status_history(): void
    {
        $pm = User::factory()->projectManager()->create(['name' => 'Daniel Wilson']);
        $project = Project::factory()->active()->create([
            'key' => 'SHW',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $item = WorkItem::factory()->forProject($project)->todo()->create(['title' => 'History Detail Card']);

        // Empty state before any transition.
        $this->actingAs($pm)->get(route('projects.work-items.show', [$project, $item]))
            ->assertOk()
            ->assertSee('Status History')
            ->assertSee('No status transitions recorded yet')
            ->assertSee('Not started')
            ->assertSee('Not completed');

        // Transition through In Progress -> Done -> Review.
        $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$project, $item]), [
            'to_status' => WorkItemStatus::InProgress->value,
        ])->assertOk();
        $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$project, $item]), [
            'to_status' => WorkItemStatus::Done->value,
        ])->assertOk();
        $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$project, $item]), [
            'to_status' => WorkItemStatus::Review->value,
        ])->assertOk();

        $this->actingAs($pm)->get(route('projects.work-items.show', [$project, $item]))
            ->assertOk()
            ->assertSee('3 recorded transitions')
            ->assertSee('Daniel Wilson')
            ->assertSee('Reopened')
            ->assertSee('1 time')
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2013}");
    }
}
