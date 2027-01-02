<?php

namespace Tests\Feature;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\BoardService;
use App\Services\BoardTransitionService;
use App\Services\ProjectMemberService;
use App\Services\WorkItemService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Task2RegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_task_2_regression_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_end_to_end_task_2_lifecycle_and_task_1_member_removal_integration(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();

        $project = Project::factory()->standard()->active()->create([
            'key' => 'E2E',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        app(BoardService::class)->ensureDefaultColumns($project);

        $devMembership = ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $dev->id,
            'added_by' => $pm->id,
        ]);
        $qaMembership = ProjectMember::factory()->create([
            'project_id' => $project->id,
            'user_id' => $qa->id,
            'added_by' => $pm->id,
        ]);

        // 1. Create Epic + two child Stories.
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Checkout Epic',
            'type' => WorkItemType::Epic->value,
            'priority' => WorkItemPriority::High->value,
            'story_points' => 0,
        ])->assertRedirect();
        $epic = WorkItem::query()->forProject($project)->epics()->firstOrFail();

        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Cart Summary',
            'type' => WorkItemType::Story->value,
            'priority' => WorkItemPriority::Medium->value,
            'story_points' => 5,
            'parent_id' => $epic->id,
            'assignee_id' => $dev->id,
        ])->assertRedirect();
        $storyA = WorkItem::query()->forProject($project)->where('item_key', 'E2E-2')->firstOrFail();

        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Payment Form',
            'type' => WorkItemType::Story->value,
            'priority' => WorkItemPriority::High->value,
            'story_points' => 8,
            'parent_id' => $epic->id,
        ])->assertRedirect();
        $storyB = WorkItem::query()->forProject($project)->where('item_key', 'E2E-3')->firstOrFail();

        // 2. Reorder Epic children on Backlog and verify persistence.
        $this->actingAs($pm)->patchJson(route('projects.backlog.reorder', $project), [
            'scope' => 'epic_children',
            'parent_id' => $epic->id,
            'item_ids' => [$storyB->id, $storyA->id],
        ])->assertOk();
        $this->assertSame(1, $storyB->fresh()->backlog_position);
        $this->assertSame(2, $storyA->fresh()->backlog_position);

        // 3. Set Review WIP limit to 1 and move Story A through lifecycle + reopen.
        $this->actingAs($pm)->patchJson(route('projects.board.wip-limits.update', $project), [
            'wip_limits' => [
                'todo' => null,
                'in_progress' => 5,
                'review' => 1,
                'done' => null,
            ],
        ])->assertOk();

        $this->travelTo(now()->startOfWeek()->setTime(9, 0));
        $firstStarted = $this->actingAs($dev)->patchJson(route('projects.work-items.transition', [$project, $storyA]), [
            'to_status' => WorkItemStatus::InProgress->value,
            'from_status' => WorkItemStatus::Todo->value,
        ])->assertOk()->json('item.started_at');

        $this->travel(2)->days();
        $this->actingAs($dev)->patchJson(route('projects.work-items.transition', [$project, $storyA]), [
            'to_status' => WorkItemStatus::Review->value,
            'from_status' => WorkItemStatus::InProgress->value,
        ])->assertOk();

        // Move Story B into Review to trigger non-blocking WIP warning (2/1).
        $wipResp = $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$project, $storyB]), [
            'to_status' => WorkItemStatus::Review->value,
            'from_status' => WorkItemStatus::Todo->value,
        ])->assertOk();
        $this->assertNotNull($wipResp->json('wip_warning'));

        // Move Story A to Done then reopen to In Progress.
        $this->actingAs($dev)->patchJson(route('projects.work-items.transition', [$project, $storyA]), [
            'to_status' => WorkItemStatus::Done->value,
            'from_status' => WorkItemStatus::Review->value,
        ])->assertOk();
        $this->assertNotNull($storyA->fresh()->done_at);

        $reopenResp = $this->actingAs($dev)->patchJson(route('projects.work-items.transition', [$project, $storyA]), [
            'to_status' => WorkItemStatus::InProgress->value,
            'from_status' => WorkItemStatus::Done->value,
        ])->assertOk();

        $storyA->refresh();
        $this->assertSame($firstStarted, $storyA->started_at?->format('Y-m-d H:i'));
        $this->assertNull($storyA->done_at);
        $this->assertSame(1, $storyA->reopened_count);
        $this->assertSame(0, $reopenResp->json('item.card_age.days'));
        $this->assertSame(4, $storyA->statusHistories()->count());

        // 4. Block Story A, edit block preserving blocked_at, verify member removal guard blocks dev and qa.
        $this->actingAs($dev)->patchJson(route('projects.work-items.block', [$project, $storyA]), [
            'blocked_reason' => 'Waiting for staging credentials',
            'blocked_owner_id' => $qa->id,
        ])->assertOk();
        $originalBlockedAt = $storyA->fresh()->blocked_at?->format('Y-m-d H:i:s');

        $this->travel(1)->days();
        $this->actingAs($pm)->patchJson(route('projects.work-items.block', [$project, $storyA]), [
            'blocked_reason' => 'Waiting for QA staging credentials',
            'blocked_owner_id' => $qa->id,
        ])->assertOk();
        $this->assertSame($originalBlockedAt, $storyA->fresh()->blocked_at?->format('Y-m-d H:i:s'));

        $memberService = app(ProjectMemberService::class);
        foreach ([$devMembership, $qaMembership] as $membership) {
            try {
                $memberService->removeMember($project, $membership);
                $this->fail('Expected member removal guard to reject active assigned/blocked owner.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }

        // 5. Non-assignee/non-reporter QA cannot unblock (policy reuses update); assignee dev unblocks, PM completes, and removal succeeds.
        $this->actingAs($qa)->patchJson(route('projects.work-items.unblock', [$project, $storyA]), [])->assertForbidden();
        $this->actingAs($dev)->patchJson(route('projects.work-items.unblock', [$project, $storyA]), [])->assertOk();
        $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$project, $storyA]), [
            'to_status' => WorkItemStatus::Done->value,
        ])->assertOk();

        $memberService->removeMember($project, $devMembership);
        $memberService->removeMember($project, $qaMembership);
        $this->assertDatabaseMissing('project_members', ['id' => $devMembership->id]);
        $this->assertDatabaseMissing('project_members', ['id' => $qaMembership->id]);
        $this->assertSame(5, $storyA->statusHistories()->count());

        // 6. Soft delete children, then Epic, and confirm deleted key is never reused.
        $this->actingAs($pm)->delete(route('projects.work-items.destroy', [$project, $epic]))
            ->assertSessionHasErrors('work_item');

        $this->actingAs($pm)->delete(route('projects.work-items.destroy', [$project, $storyA]))->assertRedirect();
        $this->actingAs($pm)->delete(route('projects.work-items.destroy', [$project, $storyB]))->assertRedirect();
        $this->actingAs($pm)->delete(route('projects.work-items.destroy', [$project, $epic]))->assertRedirect();

        $nextItem = app(WorkItemService::class)->create($pm, $project, [
            'title' => 'Follow-up Task',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Low->value,
            'story_points' => 2,
        ]);
        $this->assertSame('E2E-4', $nextItem->item_key);
    }

    public function test_five_role_permission_matrix_and_project_profiles_across_task_2_endpoints(): void
    {
        $admin = User::factory()->admin()->create();
        $managingPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $assignedPo = User::factory()->productOwner()->create();
        $otherPo = User::factory()->productOwner()->create();
        $memberDev = User::factory()->developer()->create();
        $peerDev = User::factory()->developer()->create();
        $outsiderDev = User::factory()->developer()->create();
        $memberQa = User::factory()->qa()->create();
        $outsiderQa = User::factory()->qa()->create();

        $lite = Project::factory()->lite()->active()->create([
            'key' => 'LIT',
            'manager_id' => $managingPm->id,
            'product_owner_id' => $assignedPo->id,
            'created_by' => $managingPm->id,
        ]);
        $formal = Project::factory()->formal()->active()->create([
            'key' => 'FRM',
            'manager_id' => $managingPm->id,
            'product_owner_id' => $assignedPo->id,
            'created_by' => $managingPm->id,
        ]);

        foreach ([$memberDev, $peerDev, $memberQa] as $member) {
            ProjectMember::factory()->create(['project_id' => $lite->id, 'user_id' => $member->id, 'added_by' => $managingPm->id]);
            ProjectMember::factory()->create(['project_id' => $formal->id, 'user_id' => $member->id, 'added_by' => $managingPm->id]);
        }

        $liteItemA = WorkItem::factory()->forProject($lite)->task()->create([
            'reporter_id' => $managingPm->id,
            'assignee_id' => $memberDev->id,
        ]);
        $liteItemB = WorkItem::factory()->forProject($lite)->task()->create([
            'reporter_id' => $managingPm->id,
            'assignee_id' => $memberQa->id,
        ]);

        // Outsiders and unassigned leads are denied across Task 2 endpoints.
        foreach ([$otherPm, $otherPo, $outsiderDev, $outsiderQa] as $deniedUser) {
            $this->actingAs($deniedUser)->getJson(route('projects.work-items.detail', [$lite, $liteItemA]))->assertForbidden();
            $this->actingAs($deniedUser)->patchJson(route('projects.work-items.transition', [$lite, $liteItemA]), [
                'to_status' => WorkItemStatus::InProgress->value,
            ])->assertForbidden();
            $this->actingAs($deniedUser)->patchJson(route('projects.work-items.block', [$lite, $liteItemA]), [
                'blocked_reason' => 'Blocked',
                'blocked_owner_id' => $memberDev->id,
            ])->assertForbidden();
            $this->actingAs($deniedUser)->patchJson(route('projects.backlog.reorder', $lite), [
                'scope' => 'standalone',
                'item_ids' => [$liteItemB->id, $liteItemA->id],
            ])->assertForbidden();
            $this->actingAs($deniedUser)->patchJson(route('projects.board.wip-limits.update', $lite), [
                'wip_limits' => ['todo' => null, 'in_progress' => 3, 'review' => 2, 'done' => null],
            ])->assertForbidden();
        }

        // Peer dev can view drawer JSON on assigned project, but cannot transition/block/reorder/WIP.
        $this->actingAs($peerDev)->getJson(route('projects.work-items.detail', [$lite, $liteItemA]))->assertOk();
        $this->actingAs($peerDev)->patchJson(route('projects.work-items.transition', [$lite, $liteItemA]), [
            'to_status' => WorkItemStatus::InProgress->value,
        ])->assertForbidden();
        $this->actingAs($peerDev)->patchJson(route('projects.work-items.block', [$lite, $liteItemA]), [
            'blocked_reason' => 'No access',
            'blocked_owner_id' => $memberDev->id,
        ])->assertForbidden();
        $this->actingAs($peerDev)->patchJson(route('projects.backlog.reorder', $lite), [
            'scope' => 'standalone',
            'item_ids' => [$liteItemB->id, $liteItemA->id],
        ])->assertForbidden();
        $this->actingAs($peerDev)->patchJson(route('projects.board.wip-limits.update', $lite), [
            'wip_limits' => ['todo' => null, 'in_progress' => 3, 'review' => 2, 'done' => null],
        ])->assertForbidden();

        // Assignee Dev can transition and block, cannot reorder or edit WIP limits.
        $this->actingAs($memberDev)->patchJson(route('projects.work-items.transition', [$lite, $liteItemA]), [
            'to_status' => WorkItemStatus::InProgress->value,
        ])->assertOk();
        $this->actingAs($memberDev)->patchJson(route('projects.work-items.block', [$lite, $liteItemA]), [
            'blocked_reason' => 'API offline',
            'blocked_owner_id' => $memberDev->id,
        ])->assertOk();
        $this->actingAs($memberDev)->patchJson(route('projects.backlog.reorder', $lite), [
            'scope' => 'standalone',
            'item_ids' => [$liteItemB->id, $liteItemA->id],
        ])->assertForbidden();
        $this->actingAs($memberDev)->patchJson(route('projects.board.wip-limits.update', $lite), [
            'wip_limits' => ['todo' => null, 'in_progress' => 3, 'review' => 2, 'done' => null],
        ])->assertForbidden();

        // Assigned PO can reorder backlog, transition, unblock, but cannot edit WIP limits.
        $this->actingAs($assignedPo)->patchJson(route('projects.backlog.reorder', $lite), [
            'scope' => 'standalone',
            'item_ids' => [$liteItemB->id, $liteItemA->id],
        ])->assertOk();
        $this->actingAs($assignedPo)->patchJson(route('projects.work-items.unblock', [$lite, $liteItemA]), [])->assertOk();
        $this->actingAs($assignedPo)->patchJson(route('projects.board.wip-limits.update', $lite), [
            'wip_limits' => ['todo' => null, 'in_progress' => 3, 'review' => 2, 'done' => null],
        ])->assertForbidden();

        // Admin and managing PM can configure WIP limits on both Lite and Formal projects.
        foreach ([$admin, $managingPm] as $lead) {
            $this->actingAs($lead)->patchJson(route('projects.board.wip-limits.update', $lite), [
                'wip_limits' => ['todo' => null, 'in_progress' => 4, 'review' => 2, 'done' => null],
            ])->assertOk();
            $this->actingAs($lead)->patchJson(route('projects.board.wip-limits.update', $formal), [
                'wip_limits' => ['todo' => null, 'in_progress' => 5, 'review' => 3, 'done' => null],
            ])->assertOk();
        }

        // Lite hides Sprints everywhere on Task 2 pages while Formal shows Sprints.
        $liteBoard = $this->actingAs($admin)->get(route('board.index', ['project' => $lite->key]))->assertOk();
        $liteNavKeys = collect($liteBoard->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertNotContains('sprints', $liteNavKeys);

        $formalBoard = $this->actingAs($admin)->get(route('board.index', ['project' => $formal->key]))->assertOk();
        $formalNavKeys = collect($formalBoard->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => collect($group['items'])->pluck('key'))
            ->all();
        $this->assertContains('sprints', $formalNavKeys);
    }

    public function test_edge_cases_and_invalid_inputs_are_handled_safely(): void
    {
        $pm = User::factory()->projectManager()->create();
        $inactiveOwner = User::factory()->inactive()->create(['name' => 'Former Member']);
        $projectA = Project::factory()->standard()->active()->create([
            'key' => 'EDA',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $projectB = Project::factory()->standard()->active()->create([
            'key' => 'EDB',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $itemA = WorkItem::factory()->forProject($projectA)->story()->create([
            'reporter_id' => $pm->id,
            'assignee_id' => $inactiveOwner->id,
        ]);
        $itemA->forceFill([
            'is_blocked' => true,
            'blocked_reason' => 'Historical block',
            'blocked_owner_id' => $inactiveOwner->id,
            'blocked_at' => now()->subDay(),
        ])->save();

        $itemB = WorkItem::factory()->forProject($projectB)->story()->create([
            'reporter_id' => $pm->id,
        ]);

        // Out-of-range position clamps cleanly; invalid position returns 422.
        $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$projectA, $itemA]), [
            'to_status' => WorkItemStatus::InProgress->value,
            'position' => 999,
        ])->assertOk();
        $this->assertSame(0, $itemA->fresh()->board_position);

        $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$projectA, $itemA]), [
            'to_status' => WorkItemStatus::Review->value,
            'position' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors('position');

        $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$projectA, $itemA]), [
            'to_status' => WorkItemStatus::Review->value,
            'position' => 'abc',
        ])->assertUnprocessable()->assertJsonValidationErrors('position');

        // Malformed non-array reorder payload returns 422.
        $this->actingAs($pm)->patchJson(route('projects.backlog.reorder', $projectA), [
            'scope' => 'standalone',
            'item_ids' => 'not-an-array',
        ])->assertUnprocessable()->assertJsonValidationErrors('item_ids');

        // Deactivated historical assignee/blocked owner still renders safely on show and drawer JSON.
        $this->actingAs($pm)->get(route('projects.work-items.show', [$projectA, $itemA]))
            ->assertOk()
            ->assertSee('Former Member');
        $this->actingAs($pm)->getJson(route('projects.work-items.detail', [$projectA, $itemA]))
            ->assertOk()
            ->assertJsonPath('assignee.name', 'Former Member')
            ->assertJsonPath('blocked_owner.name', 'Former Member');

        // Cross-project URLs consistently return 404 across all mutating work item endpoints.
        $this->actingAs($pm)->put(route('projects.work-items.update', [$projectA, $itemB]), [
            'title' => 'Nope',
            'type' => WorkItemType::Story->value,
            'priority' => WorkItemPriority::Low->value,
            'story_points' => 1,
        ])->assertNotFound();
        $this->actingAs($pm)->patch(route('projects.work-items.assign', [$projectA, $itemB]), [
            'assignee_id' => null,
        ])->assertNotFound();
        $this->actingAs($pm)->patchJson(route('projects.work-items.parent.update', [$projectA, $itemB]), [
            'parent_id' => null,
        ])->assertNotFound();
        $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$projectA, $itemB]), [
            'to_status' => WorkItemStatus::InProgress->value,
        ])->assertNotFound();
        $this->actingAs($pm)->patchJson(route('projects.work-items.block', [$projectA, $itemB]), [
            'blocked_reason' => 'Cross',
            'blocked_owner_id' => $pm->id,
        ])->assertNotFound();
        $this->actingAs($pm)->patchJson(route('projects.work-items.unblock', [$projectA, $itemB]), [])->assertNotFound();

        // Direct service transition eagerly loads blockedOwner.
        $result = app(BoardTransitionService::class)->transition($pm, $projectA, $itemA, WorkItemStatus::Review);
        $this->assertTrue($result['work_item']->relationLoaded('blockedOwner'));
        $this->assertSame($inactiveOwner->id, $result['work_item']->blockedOwner?->id);
    }

    public function test_drawer_focus_trap_and_delete_cancel_reload_hooks_are_rendered(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->active()->create([
            'key' => 'A11Y',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        WorkItem::factory()->forProject($project)->story()->create(['reporter_id' => $pm->id]);

        foreach ([route('backlog.index', ['project' => $project->key]), route('board.index', ['project' => $project->key])] as $url) {
            $this->actingAs($pm)->get($url)
                ->assertOk()
                ->assertSee('handleTab', false)
                ->assertSee('focusableElements', false)
                ->assertSee('x-ref="panel"', false)
                ->assertSee('pendingReloadOnDeleteCancel', false)
                ->assertSee('@modal-closed.window', false);
        }
    }

    public function test_task_1_project_delete_cascades_task_2_records_cleanly(): void
    {
        $admin = User::factory()->admin()->create();
        $project = Project::factory()->standard()->active()->create([
            'key' => 'CAS',
            'manager_id' => $admin->id,
            'created_by' => $admin->id,
        ]);
        app(BoardService::class)->ensureDefaultColumns($project);

        $item = WorkItem::factory()->forProject($project)->story()->create(['reporter_id' => $admin->id]);
        StatusHistory::factory()->forWorkItem($item)->changedBy($admin)->create();

        $this->assertDatabaseCount('board_columns', 4);
        $this->assertDatabaseCount('work_items', 1);
        $this->assertDatabaseCount('status_histories', 1);

        $this->actingAs($admin)->delete(route('projects.destroy', $project))
            ->assertRedirect(route('projects.index'));

        $this->assertDatabaseCount('projects', 0);
        $this->assertDatabaseCount('board_columns', 0);
        $this->assertDatabaseCount('work_items', 0);
        $this->assertDatabaseCount('status_histories', 0);
    }

    public function test_backlog_and_board_query_counts_do_not_scale_with_work_items(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->standard()->active()->create([
            'key' => 'PRF',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id, 'added_by' => $pm->id]);
        app(BoardService::class)->ensureDefaultColumns($project);

        $epic = WorkItem::factory()->forProject($project)->epic()->create(['reporter_id' => $pm->id]);
        WorkItem::factory()->forProject($project)->story()->withParent($epic)->blocked('Wait', $dev)->create([
            'reporter_id' => $pm->id,
            'assignee_id' => $dev->id,
        ]);

        // Backlog small dataset query count.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('backlog.index', ['project' => $project->key]))->assertOk();
        $backlogSmall = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Board small dataset query count and confirm no FOR UPDATE write lock when columns exist.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('board.index', ['project' => $project->key]))->assertOk();
        $boardSmallLog = DB::getQueryLog();
        DB::disableQueryLog();
        $boardSmall = count($boardSmallLog);
        $this->assertSame(
            0,
            collect($boardSmallLog)->filter(fn (array $entry): bool => str_contains(strtolower($entry['query']), 'for update'))->count()
        );

        // Expand dataset with 8 more items across statuses and blocked states.
        WorkItem::factory()->forProject($project)->task()->withParent($epic)->count(4)->create([
            'reporter_id' => $pm->id,
            'assignee_id' => $dev->id,
        ]);
        WorkItem::factory()->forProject($project)->story()->inProgress()->blocked('Dep', $dev)->count(4)->create([
            'reporter_id' => $pm->id,
            'assignee_id' => $dev->id,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('backlog.index', ['project' => $project->key]))->assertOk();
        $backlogExpanded = count(DB::getQueryLog());
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('board.index', ['project' => $project->key]))->assertOk();
        $boardExpanded = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($backlogSmall, $backlogExpanded);
        $this->assertSame($boardSmall, $boardExpanded);
    }

    public function test_singular_and_plural_labels_and_mobile_stat_card_spans(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->standard()->active()->create([
            'key' => 'GRM',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        app(BoardService::class)->updateWipLimits($project, [
            'todo' => null,
            'in_progress' => 1,
            'review' => 1,
            'done' => null,
        ]);

        // Zero stories, zero tasks (1 epic only).
        $epic = WorkItem::factory()->forProject($project)->epic()->create(['reporter_id' => $pm->id]);
        $zeroResponse = $this->actingAs($pm)->get(route('backlog.index', ['project' => $project->key]))->assertOk();
        $zeroResponse->assertSee('0 stories, 0 tasks');
        $zeroResponse->assertSee('col-span-2 lg:col-span-1', false);

        // 1 story, 1 task under the epic.
        WorkItem::factory()->forProject($project)->story()->withParent($epic)->create([
            'title' => 'Single Story',
            'reporter_id' => $pm->id,
        ]);
        $oneOneResponse = $this->actingAs($pm)->get(route('backlog.index', ['project' => $project->key]))->assertOk();
        $oneOneResponse->assertSee('1 story, 0 tasks');

        WorkItem::factory()->forProject($project)->task()->inProgress()->create([
            'title' => 'Single Task',
            'reporter_id' => $pm->id,
        ]);
        $oneOneTaskResponse = $this->actingAs($pm)->get(route('backlog.index', ['project' => $project->key]))->assertOk();
        $oneOneTaskResponse->assertSee('1 story, 1 task');

        // 1 story, 2 tasks.
        WorkItem::factory()->forProject($project)->task()->review()->create([
            'title' => 'Second Task',
            'reporter_id' => $pm->id,
        ]);
        $oneTwoResponse = $this->actingAs($pm)->get(route('backlog.index', ['project' => $project->key]))->assertOk();
        $oneTwoResponse->assertSee('1 story, 2 tasks');

        // Filtered Epic child ratio with 1 total child shows "0/1 item" (not "0/1 items").
        $filteredEpic = $this->actingAs($pm)->get(route('backlog.index', [
            'project' => $project->key,
            'search' => 'NonMatchingChildText',
            'epic' => $epic->id,
        ]))->assertOk();
        $filteredEpic->assertDontSee('0/1 items');

        $matchedEpicFilter = $this->actingAs($pm)->get(route('backlog.index', [
            'project' => $project->key,
            'type' => WorkItemType::Epic->value,
        ]))->assertOk();
        $matchedEpicFilter->assertSee('0/1 item');
        $matchedEpicFilter->assertDontSee('0/1 items');

        // Board filtering by a specific Epic succeeds (regression guard for orWhereKey bug).
        $boardEpicFilter = $this->actingAs($pm)->get(route('board.index', [
            'project' => $project->key,
            'epic' => $epic->id,
        ]))->assertOk();
        $boardEpicFilter->assertSee('Single Story');
        $boardEpicFilter->assertDontSee('Single Task');

        // Board WIP aria-label with limit = 1 uses singular "item" and 5th card spans 2 cols on mobile/tablet.
        $boardResponse = $this->actingAs($pm)->get(route('board.index', ['project' => $project->key]))->assertOk();
        $boardResponse->assertSee('WIP limit reached: 1 of 1 item in In Progress');
        $boardResponse->assertSee('WIP limit reached: 1 of 1 item in Review');
        $boardResponse->assertDontSee('1 of 1 items');
        $boardResponse->assertSee('col-span-2 lg:col-span-1', false);
    }

    public function test_direct_route_authorization_and_selector_isolation_for_all_five_roles(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $outsiderDev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $outsiderQa = User::factory()->qa()->create();

        $allowed = Project::factory()->standard()->active()->create([
            'key' => 'ALW',
            'name' => 'Allowed Workspace',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);
        $restricted = Project::factory()->formal()->active()->create([
            'key' => 'RST',
            'name' => 'Restricted Workspace',
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);

        foreach ([$dev, $qa] as $member) {
            ProjectMember::factory()->create(['project_id' => $allowed->id, 'user_id' => $member->id, 'added_by' => $pm->id]);
        }

        $restrictedItem = WorkItem::factory()->forProject($restricted)->story()->create([
            'title' => 'Top Secret Story',
            'reporter_id' => $otherPm->id,
        ]);

        // Admin sees both projects in selectors and routes.
        $this->actingAs($admin)->get(route('projects.work-items.show', [$restricted, $restrictedItem]))->assertOk();

        // Authorized roles on ALW cannot see RST in Dashboard, Backlog, or Board selectors or data.
        foreach ([$pm, $po, $dev, $qa] as $user) {
            foreach ([route('dashboard'), route('backlog.index'), route('board.index'), route('members.index')] as $url) {
                $response = $this->actingAs($user)->get($url)->assertOk();
                $response->assertDontSee('Restricted Workspace');
                $response->assertDontSee('Top Secret Story');
            }

            // Direct access to restricted project work item routes is forbidden.
            $this->actingAs($user)->get(route('projects.work-items.index', $restricted))->assertForbidden();
            $this->actingAs($user)->get(route('projects.work-items.create', $restricted))->assertForbidden();
            $this->actingAs($user)->get(route('projects.work-items.show', [$restricted, $restrictedItem]))->assertForbidden();
            $this->actingAs($user)->get(route('projects.work-items.edit', [$restricted, $restrictedItem]))->assertForbidden();
        }

        // Outsider Developer and QA see neither project anywhere.
        foreach ([$outsiderDev, $outsiderQa] as $outsider) {
            $this->actingAs($outsider)->get(route('backlog.index'))->assertOk()->assertDontSee('Allowed Workspace')->assertDontSee('Restricted Workspace');
            $this->actingAs($outsider)->get(route('board.index'))->assertOk()->assertDontSee('Allowed Workspace')->assertDontSee('Restricted Workspace');
            $this->actingAs($outsider)->get(route('projects.work-items.index', $allowed))->assertForbidden();
        }
    }
}
