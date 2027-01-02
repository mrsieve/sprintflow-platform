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
use App\Services\ProjectMemberService;
use App\Services\WorkItemKeyService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

class WorkItemFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_work_item_foundation_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_work_items_table_has_required_columns_indexes_and_sprint_fk(): void
    {
        $this->assertTrue(Schema::hasColumns('work_items', [
            'id',
            'project_id',
            'sprint_id',
            'parent_id',
            'item_number',
            'item_key',
            'title',
            'description',
            'acceptance_criteria',
            'story_points',
            'estimated_minutes',
            'type',
            'priority',
            'status',
            'assignee_id',
            'reporter_id',
            'due_date',
            'backlog_position',
            'board_position',
            'is_blocked',
            'blocked_reason',
            'blocked_owner_id',
            'blocked_at',
            'started_at',
            'done_at',
            'status_changed_at',
            'reopened_count',
            'created_at',
            'updated_at',
            'deleted_at',
        ]));

        $this->assertTrue(Schema::hasIndex('work_items', ['item_key'], 'unique'));
        $this->assertTrue(Schema::hasIndex('work_items', ['project_id', 'item_number'], 'unique'));
        $this->assertTrue(Schema::hasIndex('work_items', ['project_id', 'status']));
        $this->assertTrue(Schema::hasIndex('work_items', ['project_id', 'type']));
        $this->assertTrue(Schema::hasIndex('work_items', ['project_id', 'assignee_id']));
        $this->assertTrue(Schema::hasIndex('work_items', ['project_id', 'backlog_position']));
        $this->assertTrue(Schema::hasIndex('work_items', ['project_id', 'status', 'board_position']));
        $this->assertTrue(Schema::hasIndex('work_items', ['sprint_id']));
        $this->assertTrue(Schema::hasIndex('work_items', ['is_blocked', 'blocked_at']));
        $this->assertTrue(Schema::hasIndex('work_items', ['status_changed_at']));

        $foreignKeys = Schema::getForeignKeys('work_items');
        $fkColumns = array_merge(...array_map(static fn (array $fk): array => $fk['columns'], $foreignKeys));

        $this->assertContains('project_id', $fkColumns);
        $this->assertContains('parent_id', $fkColumns);
        $this->assertContains('assignee_id', $fkColumns);
        $this->assertContains('reporter_id', $fkColumns);
        $this->assertContains('blocked_owner_id', $fkColumns);
        $this->assertContains('sprint_id', $fkColumns);
    }

    public function test_all_four_types_priorities_statuses_and_planning_fields_persist(): void
    {
        $project = Project::factory()->create(['key' => 'WEB']);
        $reporter = User::factory()->productOwner()->create();

        $epic = WorkItem::factory()->forProject($project)->epic()->create([
            'reporter_id' => $reporter->id,
            'title' => 'Checkout Flow',
        ]);
        $story = WorkItem::factory()->forProject($project)->story()->highPriority()->inProgress()
            ->withParent($epic)
            ->withStoryPoints(8)
            ->withEstimate(150)
            ->withAcceptanceCriteria('User can complete checkout.')
            ->create(['reporter_id' => $reporter->id]);
        $task = WorkItem::factory()->forProject($project)->task()->lowPriority()->review()
            ->withParent($epic)
            ->withEstimate(60)
            ->create(['reporter_id' => $reporter->id]);
        $bug = WorkItem::factory()->forProject($project)->bug()->urgent()->done()
            ->withEstimate(30)
            ->create(['reporter_id' => $reporter->id]);

        $this->assertTrue($epic->fresh()->isEpic());
        $this->assertTrue($story->fresh()->isStory());
        $this->assertTrue($task->fresh()->isTask());
        $this->assertTrue($bug->fresh()->isBug());
        $this->assertTrue($bug->fresh()->isDone());

        $this->assertSame(WorkItemPriority::High, $story->fresh()->priority);
        $this->assertSame(WorkItemPriority::Low, $task->fresh()->priority);
        $this->assertSame(WorkItemPriority::Urgent, $bug->fresh()->priority);

        $this->assertSame(WorkItemStatus::Todo, $epic->fresh()->status);
        $this->assertSame(WorkItemStatus::InProgress, $story->fresh()->status);
        $this->assertSame(WorkItemStatus::Review, $task->fresh()->status);
        $this->assertSame(WorkItemStatus::Done, $bug->fresh()->status);

        $this->assertSame(8, $story->fresh()->story_points);
        $this->assertSame(150, $story->fresh()->estimated_minutes);
        $this->assertSame('User can complete checkout.', $story->fresh()->acceptance_criteria);
        $this->assertNotNull($story->fresh()->status_changed_at);

        $this->assertNull($epic->fresh()->formattedEstimatedTime());
        $this->assertSame('30m', $bug->fresh()->formattedEstimatedTime());
        $this->assertSame('1h', $task->fresh()->formattedEstimatedTime());
        $this->assertSame('2h 30m', $story->fresh()->formattedEstimatedTime());

        $storyWithEightHours = WorkItem::factory()->forProject($project)->withEstimate(495)->create([
            'reporter_id' => $reporter->id,
        ]);
        $this->assertSame('8h 15m', $storyWithEightHours->fresh()->formattedEstimatedTime());
    }

    public function test_work_item_key_service_generates_sequential_project_keys_and_never_reuses_deleted_keys(): void
    {
        $service = app(WorkItemKeyService::class);
        $ecp = Project::factory()->create(['key' => 'ECP', 'next_item_number' => 1]);
        $web = Project::factory()->create(['key' => 'WEB', 'next_item_number' => 1]);
        $reporter = User::factory()->developer()->create();

        $first = $service->generateNextKey($ecp);
        $this->assertSame(['item_number' => 1, 'item_key' => 'ECP-1'], $first);
        $this->assertSame(2, $ecp->next_item_number);
        $this->assertSame(2, $ecp->fresh()->next_item_number);

        $item = new WorkItem(['title' => 'First item', 'type' => WorkItemType::Task->value, 'priority' => WorkItemPriority::Medium->value]);
        $item->forceFill([
            'project_id' => $ecp->id,
            'reporter_id' => $reporter->id,
            'item_number' => $first['item_number'],
            'item_key' => $first['item_key'],
        ])->save();
        $item->delete();

        $second = $service->generateNextKey($ecp);
        $this->assertSame(['item_number' => 2, 'item_key' => 'ECP-2'], $second);
        $this->assertSame(3, $ecp->fresh()->next_item_number);

        $webFirst = $service->generateNextKey($web);
        $this->assertSame(['item_number' => 1, 'item_key' => 'WEB-1'], $webFirst);

        // Simulate stale next_item_number behind an existing soft-deleted high-water mark.
        $ecp->forceFill(['next_item_number' => 1])->save();
        $manualItem = new WorkItem(['title' => 'High number item', 'type' => WorkItemType::Task->value, 'priority' => WorkItemPriority::Medium->value]);
        $manualItem->forceFill([
            'project_id' => $ecp->id,
            'reporter_id' => $reporter->id,
            'item_number' => 5,
            'item_key' => 'ECP-5',
        ])->save();
        $manualItem->delete();

        $recovered = $service->generateNextKey($ecp);
        $this->assertSame(['item_number' => 6, 'item_key' => 'ECP-6'], $recovered);
        $this->assertSame(7, $ecp->fresh()->next_item_number);
    }

    public function test_work_item_key_service_rejects_empty_key_or_invalid_number(): void
    {
        $service = app(WorkItemKeyService::class);

        $this->assertSame('MOB-12', $service->formatKey(' mob ', 12));

        try {
            $service->formatKey('   ', 1);
            $this->fail('Expected InvalidArgumentException for empty project key.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $service->formatKey('MOB', 0);
    }

    public function test_database_enforces_unique_item_keys_and_project_item_numbers(): void
    {
        $projectA = Project::factory()->create(['key' => 'ALP']);
        $projectB = Project::factory()->create(['key' => 'BET']);
        $reporter = User::factory()->developer()->create();

        WorkItem::factory()->forProject($projectA)->create([
            'reporter_id' => $reporter->id,
            'item_number' => 1,
            'item_key' => 'ALP-1',
        ]);

        // Same item_number is allowed in a different project.
        WorkItem::factory()->forProject($projectB)->create([
            'reporter_id' => $reporter->id,
            'item_number' => 1,
            'item_key' => 'BET-1',
        ]);

        // Duplicate item_key is rejected.
        try {
            WorkItem::factory()->forProject($projectB)->create([
                'reporter_id' => $reporter->id,
                'item_number' => 2,
                'item_key' => 'ALP-1',
            ]);
            $this->fail('Expected QueryException for duplicate item_key.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        // Duplicate (project_id, item_number) is rejected.
        $this->expectException(QueryException::class);
        WorkItem::factory()->forProject($projectA)->create([
            'reporter_id' => $reporter->id,
            'item_number' => 1,
            'item_key' => 'ALP-1-DUP',
        ]);
    }

    public function test_relationships_and_soft_delete_preserve_historical_integrity(): void
    {
        $project = Project::factory()->create(['key' => 'REL']);
        $reporter = User::factory()->productOwner()->create();
        $assignee = User::factory()->developer()->create();
        $blocker = User::factory()->projectManager()->create();

        $epic = WorkItem::factory()->forProject($project)->epic()->create([
            'reporter_id' => $reporter->id,
        ]);
        $story = WorkItem::factory()->withParent($epic)->story()
            ->assignedTo($assignee)
            ->blocked('Awaiting API spec.', $blocker)
            ->create(['reporter_id' => $reporter->id]);

        $this->assertSame($project->id, $story->project->id);
        $this->assertSame($epic->id, $story->parent->id);
        $this->assertCount(1, $epic->children);
        $this->assertSame($story->id, $epic->children->first()->id);
        $this->assertSame($assignee->id, $story->assignee->id);
        $this->assertSame($reporter->id, $story->reporter->id);
        $this->assertSame($blocker->id, $story->blockedOwner->id);
        $this->assertTrue($story->belongsToProject($project));

        $this->assertCount(2, $project->workItems);
        $this->assertCount(1, $project->epics);
        $this->assertSame($epic->id, $project->epics->first()->id);
        $this->assertCount(2, $reporter->reportedWorkItems);
        $this->assertCount(1, $assignee->assignedWorkItems);
        $this->assertCount(1, $blocker->blockedWorkItems);

        // Soft-deleting the Epic preserves both the record and its child story.
        $epic->delete();
        $this->assertSoftDeleted('work_items', ['id' => $epic->id]);
        $this->assertNotNull(WorkItem::withTrashed()->find($epic->id));
        $this->assertNotNull(WorkItem::find($story->id));
    }

    public function test_mass_assignment_protects_server_managed_work_item_fields(): void
    {
        $otherProject = Project::factory()->create();
        $otherUser = User::factory()->admin()->create();
        $timestamp = now()->subDays(5);

        $item = new WorkItem([
            'title' => 'Mass assignment check',
            'type' => WorkItemType::Story->value,
            'priority' => WorkItemPriority::High->value,
            'project_id' => $otherProject->id,
            'sprint_id' => 99,
            'item_number' => 77,
            'item_key' => 'FORGED-77',
            'status' => WorkItemStatus::Done->value,
            'reporter_id' => $otherUser->id,
            'backlog_position' => 1,
            'board_position' => 4,
            'is_blocked' => true,
            'blocked_reason' => 'Forged reason',
            'blocked_owner_id' => $otherUser->id,
            'blocked_at' => $timestamp,
            'started_at' => $timestamp,
            'done_at' => $timestamp,
            'status_changed_at' => $timestamp,
            'reopened_count' => 9,
        ]);

        $this->assertNull($item->project_id);
        $this->assertNull($item->sprint_id);
        $this->assertNull($item->item_number);
        $this->assertNull($item->item_key);
        $this->assertSame(WorkItemStatus::Todo, $item->status);
        $this->assertNull($item->reporter_id);
        $this->assertNull($item->backlog_position);
        $this->assertSame(0, $item->board_position);
        $this->assertFalse($item->is_blocked);
        $this->assertNull($item->blocked_reason);
        $this->assertNull($item->blocked_owner_id);
        $this->assertNull($item->blocked_at);
        $this->assertNull($item->started_at);
        $this->assertNull($item->done_at);
        $this->assertNull($item->status_changed_at);
        $this->assertSame(0, $item->reopened_count);
    }

    public function test_accessible_by_and_query_scopes_enforce_project_isolation(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $dev = User::factory()->developer()->create();
        $qa = User::factory()->qa()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $projectA = Project::factory()->withProductOwner($po)->create([
            'key' => 'AAA',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $projectB = Project::factory()->create([
            'key' => 'BBB',
            'manager_id' => $otherPm->id,
            'created_by' => $otherPm->id,
        ]);

        ProjectMember::factory()->create(['project_id' => $projectA->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $projectB->id, 'user_id' => $qa->id]);

        $epicA = WorkItem::factory()->forProject($projectA)->epic()->create([
            'reporter_id' => $po->id,
            'backlog_position' => 2,
        ]);
        $taskA = WorkItem::factory()->forProject($projectA)->task()->inProgress()->assignedTo($dev)->create([
            'reporter_id' => $pm->id,
            'backlog_position' => 1,
        ]);
        $unpositionedA = WorkItem::factory()->forProject($projectA)->story()->create([
            'reporter_id' => $pm->id,
            'backlog_position' => null,
        ]);
        $sprintA = Sprint::factory()->forProject($projectA)->create([
            'created_by' => $pm->id,
        ]);
        $sprintItemA = WorkItem::factory()->forProject($projectA)->bug()->create([
            'reporter_id' => $pm->id,
        ]);
        $sprintItemA->forceFill(['sprint_id' => $sprintA->id])->save();

        $itemB = WorkItem::factory()->forProject($projectB)->task()->create([
            'reporter_id' => $otherPm->id,
        ]);

        $this->assertEqualsCanonicalizing(
            [$epicA->id, $taskA->id, $unpositionedA->id, $sprintItemA->id, $itemB->id],
            WorkItem::accessibleBy($admin)->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$epicA->id, $taskA->id, $unpositionedA->id, $sprintItemA->id],
            WorkItem::accessibleBy($pm)->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$epicA->id, $taskA->id, $unpositionedA->id, $sprintItemA->id],
            WorkItem::accessibleBy($po)->pluck('id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$epicA->id, $taskA->id, $unpositionedA->id, $sprintItemA->id],
            WorkItem::accessibleBy($dev)->pluck('id')->all()
        );
        $this->assertSame([$itemB->id], WorkItem::accessibleBy($qa)->pluck('id')->all());
        $this->assertSame([], WorkItem::accessibleBy($inactiveAdmin)->pluck('id')->all());

        $this->assertSame([$epicA->id], WorkItem::forProject($projectA)->epics()->pluck('id')->all());
        $this->assertSame([$taskA->id], WorkItem::forProject($projectA)->withStatus(WorkItemStatus::InProgress)->pluck('id')->all());
        $this->assertSame([$sprintItemA->id], WorkItem::forProject($projectA)->ofType(WorkItemType::Bug)->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$epicA->id, $unpositionedA->id, $sprintItemA->id],
            WorkItem::forProject($projectA)->unassigned()->pluck('id')->all()
        );
        $this->assertSame(
            [$taskA->id, $epicA->id, $unpositionedA->id],
            WorkItem::forProject($projectA)->inBacklog()->orderedForBacklog()->pluck('id')->all()
        );
    }

    public function test_work_item_factory_generates_unique_sequential_keys_and_matches_parent_project(): void
    {
        $project = Project::factory()->create(['key' => 'FAC', 'next_item_number' => 1]);
        $items = WorkItem::factory()->count(3)->forProject($project)->create();

        $this->assertSame(['FAC-1', 'FAC-2', 'FAC-3'], $items->pluck('item_key')->all());
        $this->assertSame([1, 2, 3], $items->pluck('item_number')->all());
        $this->assertSame(4, $project->fresh()->next_item_number);

        $child = WorkItem::factory()->withParent($items->first())->create();
        $this->assertSame($project->id, $child->project_id);
        $this->assertSame('FAC-4', $child->item_key);
    }

    public function test_work_item_policy_enforces_roles_membership_and_cross_project_isolation(): void
    {
        $admin = User::factory()->admin()->create();
        $managingPm = User::factory()->projectManager()->create();
        $otherPm = User::factory()->projectManager()->create();
        $assignedPo = User::factory()->productOwner()->create();
        $memberPo = User::factory()->productOwner()->create();
        $outsiderPo = User::factory()->productOwner()->create();
        $memberDev = User::factory()->developer()->create();
        $peerDev = User::factory()->developer()->create();
        $outsiderDev = User::factory()->developer()->create();
        $memberQa = User::factory()->qa()->create();
        $outsiderQa = User::factory()->qa()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();

        $project = Project::factory()->withProductOwner($assignedPo)->lite()->create([
            'key' => 'POL',
            'manager_id' => $managingPm->id,
            'created_by' => $managingPm->id,
        ]);

        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $memberPo->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $memberDev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $peerDev->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $memberQa->id]);

        $item = WorkItem::factory()->forProject($project)->assignedTo($memberDev)->create([
            'reporter_id' => $memberQa->id,
        ]);

        // viewAny and create (authorized project users, including on Lite projects)
        foreach ([$admin, $managingPm, $assignedPo, $memberPo, $memberDev, $peerDev, $memberQa] as $authorizedUser) {
            $this->assertTrue(Gate::forUser($authorizedUser)->allows('viewAny', [WorkItem::class, $project]));
            $this->assertTrue(Gate::forUser($authorizedUser)->allows('view', $item));
            $this->assertTrue(Gate::forUser($authorizedUser)->allows('create', [WorkItem::class, $project]));
        }

        foreach ([$otherPm, $outsiderPo, $outsiderDev, $outsiderQa, $inactiveAdmin] as $unauthorizedUser) {
            $this->assertFalse(Gate::forUser($unauthorizedUser)->allows('viewAny', [WorkItem::class, $project]));
            $this->assertFalse(Gate::forUser($unauthorizedUser)->allows('view', $item));
            $this->assertFalse(Gate::forUser($unauthorizedUser)->allows('create', [WorkItem::class, $project]));
        }

        // update: Admin, managing PM, assigned PO, assignee, reporter
        foreach ([$admin, $managingPm, $assignedPo, $memberDev, $memberQa] as $updater) {
            $this->assertTrue(Gate::forUser($updater)->allows('update', $item));
        }
        foreach ([$memberPo, $peerDev, $otherPm, $outsiderPo, $outsiderDev, $outsiderQa, $inactiveAdmin] as $nonUpdater) {
            $this->assertFalse(Gate::forUser($nonUpdater)->allows('update', $item));
        }

        // assign and soft delete: Admin, managing PM, assigned PO only
        foreach ([$admin, $managingPm, $assignedPo] as $lead) {
            $this->assertTrue(Gate::forUser($lead)->allows('assign', $item));
            $this->assertTrue(Gate::forUser($lead)->allows('delete', $item));
        }
        foreach ([$memberPo, $memberDev, $peerDev, $memberQa, $otherPm, $outsiderPo, $outsiderDev, $outsiderQa, $inactiveAdmin] as $nonLead) {
            $this->assertFalse(Gate::forUser($nonLead)->allows('assign', $item));
            $this->assertFalse(Gate::forUser($nonLead)->allows('delete', $item));
        }

        // restore and forceDelete: Admin only (inactive Admin still denied)
        $this->assertTrue(Gate::forUser($admin)->allows('restore', $item));
        $this->assertTrue(Gate::forUser($admin)->allows('forceDelete', $item));

        foreach ([$managingPm, $assignedPo, $memberDev, $memberQa, $inactiveAdmin] as $nonAdmin) {
            $this->assertFalse(Gate::forUser($nonAdmin)->allows('restore', $item));
            $this->assertFalse(Gate::forUser($nonAdmin)->allows('forceDelete', $item));
        }

        // Former assignee who is no longer a project member cannot update the item.
        $formerMemberItem = WorkItem::factory()->forProject($project)->assignedTo($outsiderDev)->create([
            'reporter_id' => $outsiderQa->id,
        ]);
        $this->assertFalse(Gate::forUser($outsiderDev)->allows('update', $formerMemberItem));
        $this->assertFalse(Gate::forUser($outsiderQa)->allows('update', $formerMemberItem));
    }

    public function test_member_removal_blocks_unfinished_assigned_items_and_active_blocked_ownership(): void
    {
        $service = app(ProjectMemberService::class);
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create(['name' => 'Ethan Parker']);
        $otherDev = User::factory()->developer()->create();

        $projectA = Project::factory()->create(['key' => 'RMA', 'manager_id' => $pm->id, 'created_by' => $pm->id]);
        $projectB = Project::factory()->create(['key' => 'RMB', 'manager_id' => $pm->id, 'created_by' => $pm->id]);

        $membershipA = ProjectMember::factory()->create(['project_id' => $projectA->id, 'user_id' => $dev->id, 'added_by' => $pm->id]);
        $membershipB = ProjectMember::factory()->create(['project_id' => $projectB->id, 'user_id' => $dev->id, 'added_by' => $pm->id]);

        // Unfinished item in projectA blocks removal from projectA, but not projectB.
        $unfinishedItem = WorkItem::factory()->forProject($projectA)->inProgress()->assignedTo($dev)->create([
            'reporter_id' => $pm->id,
        ]);

        try {
            $service->removeMember($projectA, $membershipA);
            $this->fail('Expected ValidationException when member has an unfinished assigned work item.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('1 unfinished assigned work item', $exception->errors()['member'][0]);
        }
        $this->assertDatabaseHas('project_members', ['id' => $membershipA->id]);

        // HTTP delete surfaces validation error back to the Members page.
        $this->actingAs($pm)
            ->from(route('members.index', ['project' => $projectA->key]))
            ->delete(route('projects.members.destroy', [$projectA, $membershipA]))
            ->assertRedirect(route('members.index', ['project' => $projectA->key]))
            ->assertSessionHasErrors('member');

        $this->actingAs($pm)
            ->followingRedirects()
            ->from(route('members.index', ['project' => $projectA->key]))
            ->delete(route('projects.members.destroy', [$projectA, $membershipA]))
            ->assertOk()
            ->assertSee('Cannot remove Ethan Parker from RMA while they still have 1 unfinished assigned work item in this project.');

        $this->actingAs($pm)
            ->followingRedirects()
            ->from(route('projects.show', $projectA))
            ->delete(route('projects.members.destroy', [$projectA, $membershipA]), ['return_to' => 'project'])
            ->assertOk()
            ->assertSee('Cannot remove Ethan Parker from RMA while they still have 1 unfinished assigned work item in this project.');

        // Removing from projectB succeeds because the unfinished item is in projectA only.
        $service->removeMember($projectB, $membershipB);
        $this->assertDatabaseMissing('project_members', ['id' => $membershipB->id]);

        // Completing the item allows removal unless active blocked ownership remains.
        $unfinishedItem->forceFill([
            'status' => WorkItemStatus::Done->value,
            'done_at' => now(),
            'is_blocked' => true,
            'blocked_reason' => 'Pending vendor sign-off.',
            'blocked_owner_id' => $dev->id,
            'blocked_at' => now(),
        ])->save();

        try {
            $service->removeMember($projectA, $membershipA);
            $this->fail('Expected ValidationException when member has active blocked ownership.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('1 active blocked item as responsible owner', $exception->errors()['member'][0]);
        }

        // Clearing blocked ownership while keeping completed item allows removal and preserves history.
        $unfinishedItem->forceFill([
            'is_blocked' => false,
            'blocked_reason' => null,
            'blocked_owner_id' => null,
            'blocked_at' => null,
        ])->save();

        // Soft-deleted unfinished items also do not block removal.
        $deletedItem = WorkItem::factory()->forProject($projectA)->todo()->assignedTo($dev)->create([
            'reporter_id' => $otherDev->id,
        ]);
        $deletedItem->delete();

        $removedName = $service->removeMember($projectA, $membershipA);
        $this->assertSame('Ethan Parker', $removedName);
        $this->assertDatabaseMissing('project_members', ['id' => $membershipA->id]);
        $this->assertSame($dev->id, $unfinishedItem->fresh()->assignee_id);
    }
}
