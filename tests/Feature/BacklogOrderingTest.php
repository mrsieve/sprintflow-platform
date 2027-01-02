<?php

namespace Tests\Feature;

use App\Enums\WorkItemPriority;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BacklogOrderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_backlog_ordering_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_guests_and_inactive_users_cannot_reorder_backlog(): void
    {
        $project = Project::factory()->active()->create(['key' => 'AUT']);
        $item = WorkItem::factory()->forProject($project)->story()->create();

        $this->patchJson(route('projects.backlog.reorder', $project), [
            'scope' => 'standalone',
            'item_ids' => [$item->id],
        ])->assertUnauthorized();

        $this->patch(route('projects.backlog.reorder', $project), [
            'scope' => 'standalone',
            'item_ids' => [$item->id],
        ])->assertRedirect(route('login'));

        $inactiveAdmin = User::factory()->inactive()->admin()->create();
        $this->actingAs($inactiveAdmin)
            ->patchJson(route('projects.backlog.reorder', $project), [
                'scope' => 'standalone',
                'item_ids' => [$item->id],
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_reorder_authorization_allows_only_admin_managing_pm_and_assigned_po(): void
    {
        $admin = User::factory()->admin()->create();
        $managingPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $assignedPo = User::factory()->productOwner()->create();
        $otherPo = User::factory()->productOwner()->create();
        $developer = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $outsider = User::factory()->developer()->create();

        $project = Project::factory()->active()->create([
            'key' => 'ACL',
            'manager_id' => $managingPm->id,
            'product_owner_id' => $assignedPo->id,
            'created_by' => $managingPm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $otherPm->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $otherPo->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $developer->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $qa->id]);

        $itemA = WorkItem::factory()->forProject($project)->story()->create(['title' => 'Item A']);
        $itemB = WorkItem::factory()->forProject($project)->story()->create(['title' => 'Item B']);

        foreach ([$admin, $managingPm, $assignedPo] as $allowedUser) {
            $order = [$itemB->id, $itemA->id];
            $this->actingAs($allowedUser)
                ->patchJson(route('projects.backlog.reorder', $project), [
                    'scope' => 'standalone',
                    'item_ids' => $order,
                ])
                ->assertOk()
                ->assertJsonPath('message', 'Backlog order saved.')
                ->assertJsonPath('scope', 'standalone')
                ->assertJsonPath('positions.0.id', $itemB->id)
                ->assertJsonPath('positions.0.backlog_position', 1)
                ->assertJsonPath('positions.1.id', $itemA->id)
                ->assertJsonPath('positions.1.backlog_position', 2);
        }

        foreach ([$otherPm, $otherPo, $developer, $qa, $outsider] as $deniedUser) {
            $this->actingAs($deniedUser)
                ->patchJson(route('projects.backlog.reorder', $project), [
                    'scope' => 'standalone',
                    'item_ids' => [$itemA->id, $itemB->id],
                ])
                ->assertForbidden();
        }
    }

    public function test_reordering_epics_persists_across_refresh_and_preserves_children(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'EPC',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $epic1 = WorkItem::factory()->forProject($project)->epic()->create(['title' => 'Alpha Epic']);
        $epic2 = WorkItem::factory()->forProject($project)->epic()->create(['title' => 'Beta Epic']);
        $epic3 = WorkItem::factory()->forProject($project)->epic()->create(['title' => 'Gamma Epic']);

        $child1 = WorkItem::factory()->forProject($project)->story()->withParent($epic1)->create(['title' => 'Child of Alpha']);

        $this->actingAs($pm)
            ->patchJson(route('projects.backlog.reorder', $project), [
                'scope' => 'epics',
                'parent_id' => null,
                'item_ids' => [$epic3->id, $epic1->id, $epic2->id],
            ])
            ->assertOk()
            ->assertJsonPath('positions', [
                ['id' => $epic3->id, 'backlog_position' => 1],
                ['id' => $epic1->id, 'backlog_position' => 2],
                ['id' => $epic2->id, 'backlog_position' => 3],
            ]);

        $this->assertSame(1, $epic3->fresh()->backlog_position);
        $this->assertSame(2, $epic1->fresh()->backlog_position);
        $this->assertSame(3, $epic2->fresh()->backlog_position);
        $this->assertSame($epic1->id, $child1->fresh()->parent_id);

        $response = $this->actingAs($pm)->get(route('backlog.index', ['project' => 'EPC']));
        $response->assertOk();

        $renderedEpicIds = collect($response->viewData('epicGroups'))
            ->map(fn (array $group): int => $group['epic']->id)
            ->all();

        $this->assertSame([$epic3->id, $epic1->id, $epic2->id], $renderedEpicIds);
    }

    public function test_reordering_epic_children_persists_in_backlog_and_detail_drawer_without_changing_parent(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'CHD',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $epicA = WorkItem::factory()->forProject($project)->epic()->create(['title' => 'Epic A']);
        $epicB = WorkItem::factory()->forProject($project)->epic()->create(['title' => 'Epic B']);

        $story1 = WorkItem::factory()->forProject($project)->story()->withParent($epicA)->create(['title' => 'First Story']);
        $story2 = WorkItem::factory()->forProject($project)->story()->withParent($epicA)->create(['title' => 'Second Story']);
        $bug3 = WorkItem::factory()->forProject($project)->bug()->withParent($epicA)->create(['title' => 'Third Bug']);
        $otherChild = WorkItem::factory()->forProject($project)->task()->withParent($epicB)->create([
            'title' => 'Other Epic Child',
            'backlog_position' => 7,
        ]);

        $this->actingAs($pm)
            ->patchJson(route('projects.backlog.reorder', $project), [
                'scope' => 'epic_children',
                'parent_id' => $epicA->id,
                'item_ids' => [$bug3->id, $story1->id, $story2->id],
            ])
            ->assertOk();

        $this->assertSame(1, $bug3->fresh()->backlog_position);
        $this->assertSame(2, $story1->fresh()->backlog_position);
        $this->assertSame(3, $story2->fresh()->backlog_position);
        $this->assertSame($epicA->id, $bug3->fresh()->parent_id);
        $this->assertSame($epicA->id, $story1->fresh()->parent_id);
        $this->assertSame($epicA->id, $story2->fresh()->parent_id);
        $this->assertSame(7, $otherChild->fresh()->backlog_position);
        $this->assertSame($epicB->id, $otherChild->fresh()->parent_id);

        // Persists after page refresh
        $backlogResponse = $this->actingAs($pm)->get(route('backlog.index', ['project' => 'CHD']));
        $backlogResponse->assertOk();

        $epicAGroup = collect($backlogResponse->viewData('epicGroups'))
            ->first(fn (array $group): bool => $group['epic']->id === $epicA->id);
        $this->assertSame(
            [$bug3->id, $story1->id, $story2->id],
            $epicAGroup['items']->pluck('id')->all()
        );

        // Newly created item keeps null backlog_position and sorts after ordered items
        $newStory = WorkItem::factory()->forProject($project)->story()->withParent($epicA)->create(['title' => 'New Unordered Story']);
        $this->assertNull($newStory->backlog_position);

        $detailResponse = $this->actingAs($pm)
            ->getJson(route('projects.work-items.detail', [$project, $epicA]));
        $detailResponse->assertOk();
        $this->assertSame(
            [$bug3->id, $story1->id, $story2->id, $newStory->id],
            collect($detailResponse->json('children'))->pluck('id')->all()
        );
    }

    public function test_reordering_standalone_items_persists_after_refresh(): void
    {
        $po = User::factory()->productOwner()->create();
        $project = Project::factory()->active()->create([
            'key' => 'STD',
            'product_owner_id' => $po->id,
        ]);

        $s1 = WorkItem::factory()->forProject($project)->story()->create(['title' => 'Standalone 1']);
        $s2 = WorkItem::factory()->forProject($project)->task()->create(['title' => 'Standalone 2']);
        $s3 = WorkItem::factory()->forProject($project)->bug()->create(['title' => 'Standalone 3']);

        $this->actingAs($po)
            ->patchJson(route('projects.backlog.reorder', $project), [
                'scope' => 'standalone',
                'item_ids' => [$s2->id, $s3->id, $s1->id],
            ])
            ->assertOk();

        $backlogResponse = $this->actingAs($po)->get(route('backlog.index', ['project' => 'STD']));
        $backlogResponse->assertOk();

        $this->assertSame(
            [$s2->id, $s3->id, $s1->id],
            $backlogResponse->viewData('standaloneItems')->pluck('id')->all()
        );
        $this->assertNull($s2->fresh()->parent_id);
        $this->assertNull($s3->fresh()->parent_id);
        $this->assertNull($s1->fresh()->parent_id);
    }

    public function test_reorder_rejects_cross_project_duplicate_invalid_partial_and_wrong_scope_payloads(): void
    {
        $admin = User::factory()->admin()->create();
        $projectA = Project::factory()->active()->create(['key' => 'VAL']);
        $projectB = Project::factory()->active()->create(['key' => 'XPR']);

        $epicA1 = WorkItem::factory()->forProject($projectA)->epic()->create(['backlog_position' => 1]);
        $epicA2 = WorkItem::factory()->forProject($projectA)->epic()->create(['backlog_position' => 2]);
        $childA1 = WorkItem::factory()->forProject($projectA)->story()->withParent($epicA1)->create(['backlog_position' => 1]);
        $childA2 = WorkItem::factory()->forProject($projectA)->task()->withParent($epicA1)->create(['backlog_position' => 2]);
        $childOfEpicA2 = WorkItem::factory()->forProject($projectA)->story()->withParent($epicA2)->create(['backlog_position' => 1]);
        $standaloneA1 = WorkItem::factory()->forProject($projectA)->bug()->create(['backlog_position' => 1]);
        $standaloneA2 = WorkItem::factory()->forProject($projectA)->bug()->create(['backlog_position' => 2]);

        $sprint = Sprint::factory()->forProject($projectA)->create();
        $sprintItem = WorkItem::factory()->forProject($projectA)->story()->create();
        $sprintItem->forceFill(['sprint_id' => $sprint->id])->save();

        $deletedItem = WorkItem::factory()->forProject($projectA)->story()->create();
        $deletedItem->delete();

        $epicB = WorkItem::factory()->forProject($projectB)->epic()->create(['title' => 'Foreign Epic Secret']);
        $standaloneB = WorkItem::factory()->forProject($projectB)->story()->create([
            'title' => 'Foreign Story Secret',
            'backlog_position' => 1,
        ]);

        // Cross-project item in item_ids
        $crossItemResponse = $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'item_ids' => [$standaloneA1->id, $standaloneB->id],
            ]);
        $crossItemResponse->assertStatus(422)
            ->assertJsonValidationErrors('item_ids');
        $this->assertStringNotContainsString('Foreign Story Secret', $crossItemResponse->getContent());
        $this->assertSame(1, $standaloneB->fresh()->backlog_position);

        // Cross-project parent_id
        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'epic_children',
                'parent_id' => $epicB->id,
                'item_ids' => [$childA1->id, $childA2->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        // Child from another Epic in same project
        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'epic_children',
                'parent_id' => $epicA1->id,
                'item_ids' => [$childA1->id, $childOfEpicA2->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_ids');

        // Task inside epics scope
        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'epics',
                'item_ids' => [$epicA1->id, $standaloneA1->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_ids');

        // Epic inside standalone scope
        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'item_ids' => [$standaloneA1->id, $epicA1->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_ids');

        // Duplicate IDs
        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'item_ids' => [$standaloneA1->id, $standaloneA1->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_ids.0');

        // Partial / stale list missing standaloneA2
        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'item_ids' => [$standaloneA2->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_ids');

        // Sprint-assigned and soft-deleted items rejected
        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'item_ids' => [$standaloneA1->id, $standaloneA2->id, $sprintItem->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_ids');

        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'item_ids' => [$standaloneA1->id, $standaloneA2->id, $deletedItem->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_ids');

        // Empty list, invalid scope, non-integer IDs, missing/unexpected parent_id, non-Epic parent_id
        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'item_ids' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('item_ids');

        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'invalid',
                'item_ids' => [$standaloneA1->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('scope');

        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'item_ids' => ['abc', 1.5],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['item_ids.0', 'item_ids.1']);

        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'epic_children',
                'item_ids' => [$childA1->id, $childA2->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'standalone',
                'parent_id' => $epicA1->id,
                'item_ids' => [$standaloneA1->id, $standaloneA2->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        $this->actingAs($admin)
            ->patchJson(route('projects.backlog.reorder', $projectA), [
                'scope' => 'epic_children',
                'parent_id' => $standaloneA1->id,
                'item_ids' => [$childA1->id, $childA2->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        // Confirm original positions were never corrupted
        $this->assertSame(1, $epicA1->fresh()->backlog_position);
        $this->assertSame(2, $epicA2->fresh()->backlog_position);
        $this->assertSame(1, $childA1->fresh()->backlog_position);
        $this->assertSame(2, $childA2->fresh()->backlog_position);
        $this->assertSame(1, $standaloneA1->fresh()->backlog_position);
        $this->assertSame(2, $standaloneA2->fresh()->backlog_position);
    }

    public function test_epic_with_sprint_id_and_backlog_children_remains_reorderable(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'SPR',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $sprint = Sprint::factory()->forProject($project)->create();
        $epicInBacklog = WorkItem::factory()->forProject($project)->epic()->create(['title' => 'Backlog Epic']);
        $epicWithSprint = WorkItem::factory()->forProject($project)->epic()->create(['title' => 'Sprint Epic With Backlog Child']);
        $epicWithSprint->forceFill(['sprint_id' => $sprint->id])->save();
        WorkItem::factory()->forProject($project)->story()->withParent($epicWithSprint)->create(['title' => 'Backlog Child']);

        $this->actingAs($pm)
            ->patchJson(route('projects.backlog.reorder', $project), [
                'scope' => 'epics',
                'item_ids' => [$epicWithSprint->id, $epicInBacklog->id],
            ])
            ->assertOk();

        $this->assertSame(1, $epicWithSprint->fresh()->backlog_position);
        $this->assertSame(2, $epicInBacklog->fresh()->backlog_position);
    }

    public function test_backlog_view_controls_drag_handles_and_notices_by_context_and_role(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $liteProject = Project::factory()->lite()->active()->create([
            'key' => 'DRG',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $liteProject->id, 'user_id' => $dev->id]);

        $epicA = WorkItem::factory()->forProject($liteProject)->epic()->create(['title' => 'Epic One']);
        $epicB = WorkItem::factory()->forProject($liteProject)->epic()->create(['title' => 'Epic Two']);
        WorkItem::factory()->forProject($liteProject)->story()->withParent($epicA)->create([
            'title' => 'Child One',
            'priority' => WorkItemPriority::High,
        ]);
        WorkItem::factory()->forProject($liteProject)->story()->withParent($epicA)->create([
            'title' => 'Child Two',
            'priority' => WorkItemPriority::Low,
        ]);
        // Single standalone item should not render a drag handle
        WorkItem::factory()->forProject($liteProject)->task()->create(['title' => 'Solo Task']);

        // Authorized unfiltered single-project view
        $pmView = $this->actingAs($pm)->get(route('backlog.index', ['project' => 'DRG']));
        $pmView->assertOk()
            ->assertSee('data-backlog-reorder-root', false)
            ->assertSee('data-reorder-url="'.route('projects.backlog.reorder', $liteProject).'"', false)
            ->assertSee('data-backlog-sortable-group="epics"', false)
            ->assertSee('data-backlog-sortable-group="epic_children"', false)
            ->assertDontSee('data-backlog-sortable-group="standalone"', false)
            ->assertSee('data-drag-handle="epic"', false)
            ->assertSee('data-drag-handle="item"', false)
            ->assertDontSee('Clear search and filters to reorder backlog items.')
            ->assertDontSee('Select a specific project to reorder backlog items.')
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2013}");

        // Verify Lite project still hides Sprints
        $items = collect($pmView->viewData('navigationGroups'))->flatMap(fn (array $group) => $group['items']);
        $this->assertNull($items->firstWhere('key', 'sprints'));

        // All Projects view disables reordering with notice
        $allProjectsView = $this->actingAs($pm)->get(route('backlog.index'));
        $allProjectsView->assertOk()
            ->assertSee('Select a specific project to reorder backlog items.')
            ->assertDontSee('data-backlog-reorder-root', false)
            ->assertDontSee('data-drag-handle=', false);

        // Filtered single-project view disables reordering with notice and Reset Filters link
        $filteredView = $this->actingAs($pm)->get(route('backlog.index', [
            'project' => 'DRG',
            'priority' => WorkItemPriority::High->value,
        ]));
        $filteredView->assertOk()
            ->assertSee('Clear search and filters to reorder backlog items.')
            ->assertSee('Reset Filters')
            ->assertDontSee('data-backlog-reorder-root', false)
            ->assertDontSee('data-drag-handle=', false);

        // Developer view is read-only (no drag handles)
        $devView = $this->actingAs($dev)->get(route('backlog.index', ['project' => 'DRG']));
        $devView->assertOk()
            ->assertDontSee('data-backlog-reorder-root', false)
            ->assertDontSee('data-drag-handle=', false);
    }
}
