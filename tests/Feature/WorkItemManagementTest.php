<?php

namespace Tests\Feature;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\ProjectMemberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WorkItemManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_work_item_management_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_guests_are_redirected_to_login_for_all_work_item_routes(): void
    {
        $project = Project::factory()->active()->create();
        $workItem = WorkItem::factory()->forProject($project)->create();

        $this->get(route('projects.work-items.index', $project))->assertRedirect(route('login'));
        $this->get(route('projects.work-items.create', $project))->assertRedirect(route('login'));
        $this->post(route('projects.work-items.store', $project), [])->assertRedirect(route('login'));
        $this->get(route('projects.work-items.show', [$project, $workItem]))->assertRedirect(route('login'));
        $this->get(route('projects.work-items.edit', [$project, $workItem]))->assertRedirect(route('login'));
        $this->put(route('projects.work-items.update', [$project, $workItem]), [])->assertRedirect(route('login'));
        $this->patch(route('projects.work-items.assign', [$project, $workItem]), [])->assertRedirect(route('login'));
        $this->delete(route('projects.work-items.destroy', [$project, $workItem]))->assertRedirect(route('login'));
    }

    public function test_inactive_user_is_logged_out_and_redirected_from_work_items(): void
    {
        $user = User::factory()->inactive()->admin()->create();
        $project = Project::factory()->active()->create();

        $this->actingAs($user)
            ->get(route('projects.work-items.index', $project))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_navigation_enables_backlog_and_hides_sprints_for_lite_projects(): void
    {
        $pm = User::factory()->projectManager()->create();
        $liteProject = Project::factory()->lite()->active()->create([
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $response = $this->actingAs($pm)->get(route('projects.work-items.index', $liteProject));
        $response->assertOk();

        $items = collect($response->viewData('navigationGroups'))
            ->flatMap(fn (array $group) => $group['items']);

        $this->assertTrue($items->firstWhere('key', 'backlog')['enabled']);
        $this->assertSame(
            route('backlog.index', ['project' => $liteProject->key]),
            $items->firstWhere('key', 'backlog')['url']
        );
        $this->assertTrue($items->firstWhere('key', 'board')['enabled']);
        $this->assertSame(
            route('board.index', ['project' => $liteProject->key]),
            $items->firstWhere('key', 'board')['url']
        );
        $this->assertNull($items->firstWhere('key', 'sprints'));
        $this->assertSame(4, $items->where('enabled', false)->count());
        $response->assertDontSee("\u{2014}");
        $response->assertDontSee("\u{2013}");
    }

    public function test_creating_all_four_types_generates_sequential_keys_and_persists_fields(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->formal()->active()->create([
            'key' => 'ECP',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        // 1. Epic (unassigned, no parent)
        $epicResponse = $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Checkout Redesign',
            'type' => WorkItemType::Epic->value,
            'priority' => WorkItemPriority::High->value,
            'description' => 'Modernize the checkout flow.',
            'acceptance_criteria' => 'All checkout screens approved.',
            'story_points' => 13,
            'estimated_minutes' => 480,
            'due_date' => '2027-02-15',
        ]);

        $epic = WorkItem::query()->where('item_key', 'ECP-1')->firstOrFail();
        $epicResponse->assertRedirect(route('projects.work-items.show', [$project, $epic]));
        $this->assertSame(1, $epic->item_number);
        $this->assertSame(WorkItemType::Epic, $epic->type);
        $this->assertSame(WorkItemPriority::High, $epic->priority);
        $this->assertSame(WorkItemStatus::Todo, $epic->status);
        $this->assertSame($pm->id, $epic->reporter_id);
        $this->assertNull($epic->sprint_id);
        $this->assertNull($epic->parent_id);
        $this->assertNotNull($epic->status_changed_at);

        // 2. Story linked to Epic and assigned to active member
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Card Payment Form',
            'type' => WorkItemType::Story->value,
            'priority' => WorkItemPriority::Urgent->value,
            'parent_id' => $epic->id,
            'assignee_id' => $dev->id,
            'story_points' => 5,
            'estimated_minutes' => 150,
            'acceptance_criteria' => 'Form validates card number.',
        ])->assertRedirect();

        $story = WorkItem::query()->where('item_key', 'ECP-2')->firstOrFail();
        $this->assertSame(2, $story->item_number);
        $this->assertSame($epic->id, $story->parent_id);
        $this->assertSame($dev->id, $story->assignee_id);
        $this->assertSame('2h 30m', $story->formattedEstimatedTime());

        // 3. Task with blank story points defaulting to 0
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Add card icon assets',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Low->value,
            'parent_id' => $epic->id,
            'story_points' => '',
            'estimated_minutes' => '',
        ])->assertRedirect();

        $task = WorkItem::query()->where('item_key', 'ECP-3')->firstOrFail();
        $this->assertSame(0, $task->story_points);
        $this->assertNull($task->estimated_minutes);

        // 4. Bug type
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Fix coupon discount rounding',
            'type' => WorkItemType::Bug->value,
            'priority' => WorkItemPriority::Medium->value,
            'story_points' => 2,
            'estimated_minutes' => 60,
        ])->assertRedirect();

        $bug = WorkItem::query()->where('item_key', 'ECP-4')->firstOrFail();
        $this->assertSame(WorkItemType::Bug, $bug->type);
        $this->assertSame(5, $project->fresh()->next_item_number);
    }

    public function test_work_item_crud_works_on_draft_and_active_projects(): void
    {
        $pm = User::factory()->projectManager()->create();
        $draftProject = Project::factory()->draft()->create([
            'key' => 'DRF',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $this->actingAs($pm)->post(route('projects.work-items.store', $draftProject), [
            'title' => 'Draft backlog planning story',
            'type' => WorkItemType::Story->value,
            'priority' => WorkItemPriority::Medium->value,
            'story_points' => 3,
        ])->assertRedirect();

        $item = WorkItem::query()->where('item_key', 'DRF-1')->firstOrFail();

        $this->actingAs($pm)->put(route('projects.work-items.update', [$draftProject, $item]), [
            'title' => 'Updated draft planning story',
            'type' => WorkItemType::Story->value,
            'priority' => WorkItemPriority::High->value,
            'story_points' => 5,
        ])->assertRedirect(route('projects.work-items.show', [$draftProject, $item]));

        $this->assertSame('Updated draft planning story', $item->fresh()->title);

        $this->actingAs($pm)->delete(route('projects.work-items.destroy', [$draftProject, $item]))
            ->assertRedirect(route('projects.work-items.index', $draftProject));

        $this->assertSoftDeleted('work_items', ['id' => $item->id]);
    }

    public function test_forged_server_managed_fields_and_invalid_status_are_rejected_or_ignored(): void
    {
        $pm = User::factory()->projectManager()->create();
        $otherUser = User::factory()->admin()->create();
        $project = Project::factory()->active()->create([
            'key' => 'SEC',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $otherProject = Project::factory()->active()->create(['key' => 'OTH']);

        // Reject forged non-todo status on create
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Bypass status',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Medium->value,
            'status' => WorkItemStatus::Done->value,
        ])->assertSessionHasErrors('status');

        // Ignore forged project_id, item_number, item_key, reporter_id, sprint_id on create
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Safe created item',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Medium->value,
            'status' => WorkItemStatus::Todo->value,
            'project_id' => $otherProject->id,
            'item_number' => 999,
            'item_key' => 'OTH-999',
            'reporter_id' => $otherUser->id,
            'sprint_id' => 77,
        ])->assertRedirect();

        $item = WorkItem::query()->where('item_key', 'SEC-1')->firstOrFail();
        $this->assertSame($project->id, $item->project_id);
        $this->assertSame(1, $item->item_number);
        $this->assertSame($pm->id, $item->reporter_id);
        $this->assertNull($item->sprint_id);
        $this->assertSame(WorkItemStatus::Todo, $item->status);

        // Move item to InProgress directly to verify edit keeps status read-only.
        $item->forceFill(['status' => WorkItemStatus::InProgress->value])->save();

        // Attempt forged status change on update
        $this->actingAs($pm)->put(route('projects.work-items.update', [$project, $item]), [
            'title' => 'Attempt status change',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Medium->value,
            'status' => WorkItemStatus::Done->value,
        ])->assertSessionHasErrors('status');

        $this->assertSame(WorkItemStatus::InProgress, $item->fresh()->status);

        // Valid update without status preserves item_key, reporter_id, and current status
        $this->actingAs($pm)->put(route('projects.work-items.update', [$project, $item]), [
            'title' => 'Updated title safely',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::High->value,
            'item_key' => 'FAKE-555',
            'item_number' => 555,
            'reporter_id' => $otherUser->id,
            'project_id' => $otherProject->id,
            'sprint_id' => 88,
        ])->assertRedirect(route('projects.work-items.show', [$project, $item]));

        $fresh = $item->fresh();
        $this->assertSame('Updated title safely', $fresh->title);
        $this->assertSame('SEC-1', $fresh->item_key);
        $this->assertSame(1, $fresh->item_number);
        $this->assertSame($pm->id, $fresh->reporter_id);
        $this->assertSame($project->id, $fresh->project_id);
        $this->assertNull($fresh->sprint_id);
        $this->assertSame(WorkItemStatus::InProgress, $fresh->status);
    }

    public function test_validation_rules_return_clear_messages_for_invalid_inputs(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create(['manager_id' => $pm->id, 'created_by' => $pm->id]);

        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => '   ',
            'type' => 'invalid_type',
            'priority' => 'invalid_priority',
            'story_points' => -2,
            'estimated_minutes' => -30,
            'due_date' => 'not-a-date',
        ])->assertSessionHasErrors([
            'title',
            'type',
            'priority',
            'story_points',
            'estimated_minutes',
            'due_date',
        ]);
    }

    public function test_parent_epic_validation_prevents_invalid_cross_project_and_deleted_parents(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create(['key' => 'ECP', 'manager_id' => $pm->id, 'created_by' => $pm->id]);
        $otherProject = Project::factory()->active()->create(['key' => 'WEB']);

        $epic = WorkItem::factory()->forProject($project)->epic()->create();
        $story = WorkItem::factory()->forProject($project)->story()->create();
        $otherEpic = WorkItem::factory()->forProject($otherProject)->epic()->create();
        $deletedEpic = WorkItem::factory()->forProject($project)->epic()->create();
        $deletedEpic->delete();

        // Epic cannot have a parent
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Nested Epic',
            'type' => WorkItemType::Epic->value,
            'priority' => WorkItemPriority::Medium->value,
            'parent_id' => $epic->id,
        ])->assertSessionHasErrors('parent_id');

        // Non-Epic cannot be a parent
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Child of Story',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Medium->value,
            'parent_id' => $story->id,
        ])->assertSessionHasErrors('parent_id');

        // Cross-project Epic rejected
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Cross-project Child',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Medium->value,
            'parent_id' => $otherEpic->id,
        ])->assertSessionHasErrors('parent_id');

        // Soft-deleted Epic rejected
        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'Child of Deleted Epic',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Medium->value,
            'parent_id' => $deletedEpic->id,
        ])->assertSessionHasErrors('parent_id');

        // Self-parenting rejected on update
        $this->actingAs($pm)->put(route('projects.work-items.update', [$project, $epic]), [
            'title' => $epic->title,
            'type' => WorkItemType::Epic->value,
            'priority' => $epic->priority->value,
            'parent_id' => $epic->id,
        ])->assertSessionHasErrors('parent_id');

        // Changing Epic type while it has active child is rejected
        WorkItem::factory()->forProject($project)->story()->withParent($epic)->create();
        $this->actingAs($pm)->put(route('projects.work-items.update', [$project, $epic]), [
            'title' => $epic->title,
            'type' => WorkItemType::Story->value,
            'priority' => $epic->priority->value,
        ])->assertSessionHasErrors('type');
    }

    public function test_assignee_validation_and_lead_only_assignment_permissions(): void
    {
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $inactiveMember = User::factory()->inactive()->developer()->create();
        $otherMember = User::factory()->developer()->create();

        $project = Project::factory()->active()->create([
            'key' => 'ASG',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);
        $otherProject = Project::factory()->active()->create(['key' => 'OTH']);

        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $qa->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $inactiveMember->id]);
        ProjectMember::factory()->create(['project_id' => $otherProject->id, 'user_id' => $otherMember->id]);

        // PM cannot assign non-member, inactive member, cross-project member, or PM without membership
        foreach ([$inactiveMember->id, $otherMember->id, $pm->id, $po->id] as $ineligibleId) {
            $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
                'title' => 'Invalid Assignee Test',
                'type' => WorkItemType::Task->value,
                'priority' => WorkItemPriority::Medium->value,
                'assignee_id' => $ineligibleId,
            ])->assertSessionHasErrors('assignee_id');
        }

        // Developer cannot assign on create even to themselves (forged request)
        $this->actingAs($dev)->post(route('projects.work-items.store', $project), [
            'title' => 'Dev Forged Assign',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Medium->value,
            'assignee_id' => $dev->id,
        ])->assertSessionHasErrors('assignee_id');

        // Developer can create unassigned item
        $this->actingAs($dev)->post(route('projects.work-items.store', $project), [
            'title' => 'Dev Unassigned Task',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Medium->value,
        ])->assertRedirect();

        $task = WorkItem::query()->where('item_key', 'ASG-1')->firstOrFail();
        $this->assertNull($task->assignee_id);

        // PO can assign eligible member via dedicated assign endpoint
        $this->actingAs($po)->patch(route('projects.work-items.assign', [$project, $task]), [
            'assignee_id' => $dev->id,
        ])->assertRedirect(route('projects.work-items.show', [$project, $task]));
        $this->assertSame($dev->id, $task->fresh()->assignee_id);

        // Developer cannot call assign endpoint
        $this->actingAs($dev)->patch(route('projects.work-items.assign', [$project, $task]), [
            'assignee_id' => $qa->id,
        ])->assertForbidden();

        // Developer cannot reassign via forged update request
        $this->actingAs($dev)->put(route('projects.work-items.update', [$project, $task]), [
            'title' => 'Dev Edited Title',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::High->value,
            'assignee_id' => $qa->id,
        ])->assertSessionHasErrors('assignee_id');
        $this->assertSame($dev->id, $task->fresh()->assignee_id);

        // Developer CAN edit title when omitting assignee_id
        $this->actingAs($dev)->put(route('projects.work-items.update', [$project, $task]), [
            'title' => 'Dev Edited Title Safely',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::High->value,
        ])->assertRedirect(route('projects.work-items.show', [$project, $task]));
        $this->assertSame('Dev Edited Title Safely', $task->fresh()->title);
        $this->assertSame($dev->id, $task->fresh()->assignee_id);

        // PM can unassign via dedicated endpoint
        $this->actingAs($pm)->patch(route('projects.work-items.assign', [$project, $task]), [
            'assignee_id' => '',
        ])->assertRedirect(route('projects.work-items.show', [$project, $task]));
        $this->assertNull($task->fresh()->assignee_id);
    }

    public function test_role_based_authorization_matrix_and_project_isolation(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $otherPo = User::factory()->productOwner()->create();
        $memberDev = User::factory()->developer()->create();
        $otherDev = User::factory()->developer()->create();
        $memberQa = User::factory()->qa()->create();
        $outsiderQa = User::factory()->qa()->create();

        $project = Project::factory()->active()->create([
            'key' => 'PRJ',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);

        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $memberDev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $memberQa->id]);

        $item = WorkItem::factory()->forProject($project)->task()->create([
            'reporter_id' => $pm->id,
            'assignee_id' => $memberDev->id,
        ]);

        // Outsiders denied everywhere
        foreach ([$otherPm, $otherPo, $otherDev, $outsiderQa] as $outsider) {
            $this->actingAs($outsider)->get(route('projects.work-items.index', $project))->assertForbidden();
            $this->actingAs($outsider)->get(route('projects.work-items.create', $project))->assertForbidden();
            $this->actingAs($outsider)->post(route('projects.work-items.store', $project), [])->assertForbidden();
            $this->actingAs($outsider)->get(route('projects.work-items.show', [$project, $item]))->assertForbidden();
            $this->actingAs($outsider)->get(route('projects.work-items.edit', [$project, $item]))->assertForbidden();
            $this->actingAs($outsider)->put(route('projects.work-items.update', [$project, $item]), [])->assertForbidden();
            $this->actingAs($outsider)->patch(route('projects.work-items.assign', [$project, $item]), [])->assertForbidden();
            $this->actingAs($outsider)->delete(route('projects.work-items.destroy', [$project, $item]))->assertForbidden();
        }

        // Member QA who is neither reporter nor assignee can view/create, cannot edit/assign/delete
        $this->actingAs($memberQa)->get(route('projects.work-items.index', $project))->assertOk();
        $this->actingAs($memberQa)->get(route('projects.work-items.show', [$project, $item]))->assertOk();
        $this->actingAs($memberQa)->get(route('projects.work-items.create', $project))->assertOk();
        $this->actingAs($memberQa)->get(route('projects.work-items.edit', [$project, $item]))->assertForbidden();
        $this->actingAs($memberQa)->patch(route('projects.work-items.assign', [$project, $item]), [])->assertForbidden();
        $this->actingAs($memberQa)->delete(route('projects.work-items.destroy', [$project, $item]))->assertForbidden();

        // Assigned Dev can edit, cannot delete
        $this->actingAs($memberDev)->get(route('projects.work-items.edit', [$project, $item]))->assertOk();
        $this->actingAs($memberDev)->delete(route('projects.work-items.destroy', [$project, $item]))->assertForbidden();

        // Admin, managing PM, and assigned PO can view edit page
        foreach ([$admin, $pm, $po] as $lead) {
            $this->actingAs($lead)->get(route('projects.work-items.index', $project))->assertOk();
            $this->actingAs($lead)->get(route('projects.work-items.show', [$project, $item]))->assertOk();
            $this->actingAs($lead)->get(route('projects.work-items.edit', [$project, $item]))->assertOk();
        }
    }

    public function test_cross_project_urls_return_not_found(): void
    {
        $admin = User::factory()->admin()->create();
        $projectA = Project::factory()->active()->create(['key' => 'PRJA']);
        $projectB = Project::factory()->active()->create(['key' => 'PRJB']);
        $itemInB = WorkItem::factory()->forProject($projectB)->task()->create();

        $this->actingAs($admin)->get(route('projects.work-items.show', [$projectA, $itemInB]))->assertNotFound();
        $this->actingAs($admin)->get(route('projects.work-items.edit', [$projectA, $itemInB]))->assertNotFound();
        $this->actingAs($admin)->put(route('projects.work-items.update', [$projectA, $itemInB]), [])->assertNotFound();
        $this->actingAs($admin)->patch(route('projects.work-items.assign', [$projectA, $itemInB]), [])->assertNotFound();
        $this->actingAs($admin)->delete(route('projects.work-items.destroy', [$projectA, $itemInB]))->assertNotFound();
    }

    public function test_soft_deleting_epic_with_children_is_blocked_and_deleted_keys_are_never_reused(): void
    {
        $admin = User::factory()->admin()->create();
        $project = Project::factory()->active()->create(['key' => 'DEL']);

        $epic = WorkItem::factory()->forProject($project)->epic()->create();
        $child = WorkItem::factory()->forProject($project)->story()->withParent($epic)->create();

        $this->actingAs($admin)
            ->from(route('projects.work-items.show', [$project, $epic]))
            ->delete(route('projects.work-items.destroy', [$project, $epic]))
            ->assertRedirect(route('projects.work-items.show', [$project, $epic]))
            ->assertSessionHasErrors('work_item');

        $this->assertNull($epic->fresh()->deleted_at);
        $this->assertSame($epic->id, $child->fresh()->parent_id);

        // Delete child first, then deleting Epic succeeds.
        $this->actingAs($admin)->delete(route('projects.work-items.destroy', [$project, $child]))
            ->assertRedirect(route('projects.work-items.index', $project));
        $this->assertSoftDeleted('work_items', ['id' => $child->id]);

        // Soft-deleted item URL returns 404.
        $this->actingAs($admin)->get(route('projects.work-items.show', [$project, $child]))->assertNotFound();

        $this->actingAs($admin)->delete(route('projects.work-items.destroy', [$project, $epic]))
            ->assertRedirect(route('projects.work-items.index', $project));
        $this->assertSoftDeleted('work_items', ['id' => $epic->id]);

        // Creating a new item must NOT reuse DEL-1 or DEL-2.
        $this->actingAs($admin)->post(route('projects.work-items.store', $project), [
            'title' => 'Fresh Item After Deletes',
            'type' => WorkItemType::Task->value,
            'priority' => WorkItemPriority::Low->value,
        ])->assertRedirect();

        $this->assertTrue(WorkItem::query()->where('item_key', 'DEL-3')->exists());
    }

    public function test_assigned_work_item_integrates_with_member_removal_guard(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $project = Project::factory()->active()->create([
            'key' => 'MEM',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $membership = ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        $this->actingAs($pm)->post(route('projects.work-items.store', $project), [
            'title' => 'In-flight feature',
            'type' => WorkItemType::Story->value,
            'priority' => WorkItemPriority::Medium->value,
            'assignee_id' => $dev->id,
        ])->assertRedirect();

        $item = WorkItem::query()->where('item_key', 'MEM-1')->firstOrFail();

        $memberService = app(ProjectMemberService::class);
        try {
            $memberService->removeMember($project, $membership);
            $this->fail('Expected ValidationException when removing member with unfinished assigned work item.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('member', $exception->errors());
        }

        // Unassigning allows removal cleanly.
        $this->actingAs($pm)->patch(route('projects.work-items.assign', [$project, $item]), [
            'assignee_id' => '',
        ])->assertRedirect();

        $memberService->removeMember($project, $membership->fresh());
        $this->assertDatabaseMissing('project_members', ['id' => $membership->id]);
    }

    public function test_project_detail_displays_work_items_summary_and_escapes_html(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'UIX',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $item = WorkItem::factory()->forProject($project)->bug()->create([
            'title' => '<script>alert("xss")</script> Safe Title',
            'description' => '<b>Bold Desc</b>',
            'acceptance_criteria' => '<i>Italic AC</i>',
        ]);

        $projectResponse = $this->actingAs($pm)->get(route('projects.show', $project));
        $projectResponse->assertOk()
            ->assertSee('Work Items')
            ->assertSee($item->item_key)
            ->assertSee(route('projects.work-items.index', $project), false)
            ->assertDontSee('<script>alert("xss")</script>', false)
            ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false)
            ->assertDontSee("\u{2014}")
            ->assertDontSee("\u{2013}");

        $detailResponse = $this->actingAs($pm)->get(route('projects.work-items.show', [$project, $item]));
        $detailResponse->assertOk()
            ->assertDontSee('<b>Bold Desc</b>', false)
            ->assertDontSee('<i>Italic AC</i>', false)
            ->assertSee('&lt;b&gt;Bold Desc&lt;/b&gt;', false)
            ->assertSee('&lt;i&gt;Italic AC&lt;/i&gt;', false);
    }

    public function test_work_items_index_paginates_large_project_lists(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'PGN',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        WorkItem::factory()->count(18)->forProject($project)->task()->create();

        $page1 = $this->actingAs($pm)->get(route('projects.work-items.index', $project));
        $page1->assertOk();
        $this->assertCount(15, $page1->viewData('workItems')->items());
        $this->assertSame(18, $page1->viewData('workItems')->total());

        $page2 = $this->actingAs($pm)->get(route('projects.work-items.index', [$project, 'page' => 2]));
        $page2->assertOk();
        $this->assertCount(3, $page2->viewData('workItems')->items());
    }
}
