<?php

namespace Tests\Feature;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Sprint;
use App\Models\User;
use App\Models\WorkItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BacklogInterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_backlog_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_guests_and_inactive_users_cannot_access_backlog_routes(): void
    {
        $project = Project::factory()->active()->create();
        $item = WorkItem::factory()->forProject($project)->create();

        $this->get(route('backlog.index'))->assertRedirect(route('login'));
        $this->get(route('projects.work-items.detail', [$project, $item]))->assertRedirect(route('login'));
        $this->patch(route('projects.work-items.parent.update', [$project, $item]), [])->assertRedirect(route('login'));

        $inactive = User::factory()->inactive()->admin()->create();
        $this->actingAs($inactive)
            ->get(route('backlog.index'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_backlog_sidebar_is_enabled_active_and_hides_sprints_for_lite_projects(): void
    {
        $pm = User::factory()->projectManager()->create();
        $liteProject = Project::factory()->lite()->active()->create([
            'key' => 'LIT',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $response = $this->actingAs($pm)->get(route('backlog.index', ['project' => $liteProject->key]));
        $response->assertOk();

        $items = collect($response->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => $group['items']);

        $backlogItem = $items->firstWhere('key', 'backlog');
        $this->assertTrue($backlogItem['enabled']);
        $this->assertTrue($backlogItem['active']);
        $this->assertSame(route('backlog.index', ['project' => 'LIT']), $backlogItem['url']);
        $this->assertNull($items->firstWhere('key', 'sprints'));
        $this->assertSame(4, $items->where('enabled', false)->count());

        $response->assertSee('aria-current="page"', false);
        $response->assertSee(route('backlog.index', ['project' => 'LIT']), false);
        $response->assertDontSee("\u{2014}");
        $response->assertDontSee("\u{2013}");
    }

    public function test_all_projects_backlog_scopes_strictly_by_role_and_ignores_unauthorized_project_key(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $projectA = Project::factory()->active()->create([
            'key' => 'PRJA',
            'name' => 'Alpha Portal',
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

        $itemA = WorkItem::factory()->forProject($projectA)->story()->create(['title' => 'Alpha Backlog Story']);
        $itemB = WorkItem::factory()->forProject($projectB)->story()->create(['title' => 'Beta Restricted Story']);

        $this->actingAs($admin)->get(route('backlog.index'))
            ->assertOk()
            ->assertSee($itemA->title)
            ->assertSee($itemB->title);

        foreach ([$pm, $po, $dev, $qa] as $roleUser) {
            $this->actingAs($roleUser)->get(route('backlog.index'))
                ->assertOk()
                ->assertSee($itemA->title)
                ->assertDontSee($itemB->title)
                ->assertDontSee('Secret Beta');

            // Forged unauthorized ?project=PRJB resolves safely to All Projects without leaking PRJB.
            $this->actingAs($roleUser)->get(route('backlog.index', ['project' => 'PRJB']))
                ->assertOk()
                ->assertSee($itemA->title)
                ->assertDontSee($itemB->title)
                ->assertDontSee('Secret Beta');
        }
    }

    public function test_backlog_displays_epic_groups_badges_excludes_sprint_and_deleted_items(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->active()->create([
            'key' => 'GRP',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        $epic = WorkItem::factory()->forProject($project)->epic()->create([
            'title' => 'Checkout Modernization',
            'priority' => WorkItemPriority::High,
        ]);
        $child = WorkItem::factory()->forProject($project)->story()->withParent($epic)->assignedTo($dev)->create([
            'title' => 'Implement card validation',
            'priority' => WorkItemPriority::Urgent,
            'story_points' => 5,
            'estimated_minutes' => 150,
        ]);
        $standalone = WorkItem::factory()->forProject($project)->bug()->create([
            'title' => 'Fix header alignment',
            'priority' => WorkItemPriority::Low,
            'story_points' => 2,
        ]);
        $sprint = Sprint::factory()->forProject($project)->create();
        $sprintItem = WorkItem::factory()->forProject($project)->task()->create([
            'title' => 'Hidden Sprint Item',
        ]);
        $sprintItem->forceFill(['sprint_id' => $sprint->id])->save();

        $deletedItem = WorkItem::factory()->forProject($project)->task()->create([
            'title' => 'Soft Deleted Hidden Task',
        ]);
        $deletedItem->delete();

        $response = $this->actingAs($pm)->get(route('backlog.index', ['project' => 'GRP']));
        $response->assertOk()
            ->assertSee($epic->item_key)
            ->assertSee('Checkout Modernization')
            ->assertSee($child->item_key)
            ->assertSee('Implement card validation')
            ->assertSee('2h 30m')
            ->assertSee($standalone->item_key)
            ->assertSee('Fix header alignment')
            ->assertSee('No Epic')
            ->assertSee('Urgent')
            ->assertSee('High')
            ->assertSee('Low')
            ->assertSee('data-work-item-id="'.$child->id.'"', false)
            ->assertDontSee('Hidden Sprint Item')
            ->assertDontSee('Soft Deleted Hidden Task');
    }

    public function test_search_and_filters_escape_wildcards_and_combine_correctly(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->active()->create([
            'key' => 'SRC',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        $epic = WorkItem::factory()->forProject($project)->epic()->create(['title' => 'Auth Flow']);
        $matchItem = WorkItem::factory()->forProject($project)->story()->withParent($epic)->assignedTo($dev)->create([
            'title' => 'Apply 100% secure_token! check',
            'priority' => WorkItemPriority::High,
            'description' => 'Handles literal wildcard characters.',
        ]);
        WorkItem::factory()->forProject($project)->task()->create([
            'title' => 'Normal unrelated task',
            'priority' => WorkItemPriority::Low,
        ]);

        // Literal %, _, and ! search
        $this->actingAs($pm)->get(route('backlog.index', [
            'project' => 'SRC',
            'search' => '100% secure_token!',
        ]))
            ->assertOk()
            ->assertSee($matchItem->title)
            ->assertDontSee('Normal unrelated task');

        // Type = epic
        $this->actingAs($pm)->get(route('backlog.index', [
            'project' => 'SRC',
            'type' => WorkItemType::Epic->value,
        ]))
            ->assertOk()
            ->assertSee('Auth Flow')
            ->assertDontSee('Normal unrelated task')
            ->assertDontSee($matchItem->title);

        // Epic = none
        $this->actingAs($pm)->get(route('backlog.index', [
            'project' => 'SRC',
            'epic' => 'none',
        ]))
            ->assertOk()
            ->assertSee('Normal unrelated task')
            ->assertDontSee($matchItem->title);

        // Combined assignee + priority + status
        $this->actingAs($pm)->get(route('backlog.index', [
            'project' => 'SRC',
            'assignee' => (string) $dev->id,
            'priority' => WorkItemPriority::High->value,
            'status' => WorkItemStatus::Todo->value,
        ]))
            ->assertOk()
            ->assertSee($matchItem->title)
            ->assertDontSee('Normal unrelated task');

        // No matches empty state
        $this->actingAs($pm)->get(route('backlog.index', [
            'project' => 'SRC',
            'search' => 'nonexistent_query_xyz',
        ]))
            ->assertOk()
            ->assertSee('No matching backlog items');

        // Cross-project Epic filter ID returns no matches without leaking
        $otherProject = Project::factory()->active()->create(['key' => 'OTH']);
        $otherEpic = WorkItem::factory()->forProject($otherProject)->epic()->create(['title' => 'Other Secret Epic']);
        $this->actingAs($pm)->get(route('backlog.index', [
            'project' => 'SRC',
            'epic' => (string) $otherEpic->id,
        ]))
            ->assertOk()
            ->assertSee('No matching backlog items')
            ->assertDontSee('Other Secret Epic');
    }

    public function test_empty_states_for_user_without_projects_and_empty_project_backlog(): void
    {
        $dev = User::factory()->developer()->create();

        $this->actingAs($dev)->get(route('backlog.index'))
            ->assertOk()
            ->assertSee('No accessible projects');

        $project = Project::factory()->active()->create(['key' => 'EMP']);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        $this->actingAs($dev)->get(route('backlog.index', ['project' => 'EMP']))
            ->assertOk()
            ->assertSee('Backlog is empty');
    }

    public function test_detail_drawer_json_endpoint_enforces_authorization_and_cross_project_isolation(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $outsider = User::factory()->developer()->create();

        $projectA = Project::factory()->active()->create([
            'key' => 'DRW',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $projectA->id, 'user_id' => $dev->id]);

        $projectB = Project::factory()->active()->create(['key' => 'EXT']);

        $epicA = WorkItem::factory()->forProject($projectA)->epic()->create(['title' => 'Drawer Epic']);
        WorkItem::factory()->forProject($projectB)->epic()->create(['title' => 'Foreign Epic']);
        $storyA = WorkItem::factory()->forProject($projectA)->story()->withParent($epicA)->create([
            'title' => '<script>alert("xss")</script> Safe Title',
            'description' => 'Drawer description context',
            'story_points' => 5,
            'estimated_minutes' => 90,
        ]);

        // Authorized PM receives full capabilities and same-project available Epics only
        $pmResponse = $this->actingAs($pm)
            ->getJson(route('projects.work-items.detail', [$projectA, $storyA]));

        $pmResponse->assertOk()
            ->assertJsonPath('item_key', $storyA->item_key)
            ->assertJsonPath('project.key', 'DRW')
            ->assertJsonPath('parent.id', $epicA->id)
            ->assertJsonPath('estimated_time', '1h 30m')
            ->assertJsonPath('permissions.can_update', true)
            ->assertJsonPath('permissions.can_delete', true);

        $availableEpicTitles = collect($pmResponse->json('available_epics'))->pluck('title')->all();
        $this->assertSame(['Drawer Epic'], $availableEpicTitles);

        // Developer (not assignee/reporter) can view but cannot update/delete
        $this->actingAs($dev)
            ->getJson(route('projects.work-items.detail', [$projectA, $storyA]))
            ->assertOk()
            ->assertJsonPath('permissions.can_update', false)
            ->assertJsonPath('permissions.can_delete', false)
            ->assertJsonPath('available_epics', []);

        // Outsider gets 403
        $this->actingAs($outsider)
            ->getJson(route('projects.work-items.detail', [$projectA, $storyA]))
            ->assertForbidden();

        // Cross-project mismatch returns 404
        $this->actingAs($pm)
            ->getJson(route('projects.work-items.detail', [$projectB, $storyA]))
            ->assertNotFound();

        // HTML backlog page escapes XSS title cleanly
        $this->actingAs($pm)
            ->get(route('backlog.index', ['project' => 'DRW']))
            ->assertOk()
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
    }

    public function test_drawer_parent_epic_update_enforces_same_project_epic_rules_and_permissions(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();

        $projectA = Project::factory()->active()->create([
            'key' => 'PAR',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $projectA->id, 'user_id' => $dev->id]);

        $projectB = Project::factory()->active()->create(['key' => 'OTH']);

        $epicA = WorkItem::factory()->forProject($projectA)->epic()->create(['title' => 'Valid Epic']);
        $deletedEpicA = WorkItem::factory()->forProject($projectA)->epic()->create(['title' => 'Deleted Epic']);
        $deletedEpicA->delete();
        $otherEpicB = WorkItem::factory()->forProject($projectB)->epic()->create(['title' => 'Cross Project Epic']);
        $taskA = WorkItem::factory()->forProject($projectA)->task()->create(['title' => 'Non-Epic Task']);
        $storyA = WorkItem::factory()->forProject($projectA)->story()->create(['title' => 'Child Story']);

        // Valid link via JSON
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.parent.update', [$projectA, $storyA]), [
                'parent_id' => $epicA->id,
            ])
            ->assertOk()
            ->assertJsonPath('item.parent.id', $epicA->id);

        $this->assertSame($epicA->id, $storyA->fresh()->parent_id);

        // Reject cross-project Epic
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.parent.update', [$projectA, $storyA]), [
                'parent_id' => $otherEpicB->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        // Reject soft-deleted Epic
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.parent.update', [$projectA, $storyA]), [
                'parent_id' => $deletedEpicA->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        // Reject non-Epic parent
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.parent.update', [$projectA, $storyA]), [
                'parent_id' => $taskA->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        // Reject assigning parent to an Epic
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.parent.update', [$projectA, $epicA]), [
                'parent_id' => $epicA->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('parent_id');

        // Unlink via null
        $this->actingAs($pm)
            ->patchJson(route('projects.work-items.parent.update', [$projectA, $storyA]), [
                'parent_id' => null,
            ])
            ->assertOk()
            ->assertJsonPath('item.parent', null);

        $this->assertNull($storyA->fresh()->parent_id);

        // Unauthorized developer (not assignee/reporter/lead) rejected
        $this->actingAs($dev)
            ->patchJson(route('projects.work-items.parent.update', [$projectA, $storyA]), [
                'parent_id' => $epicA->id,
            ])
            ->assertForbidden();
    }
}
