<?php

namespace Tests\Feature;

use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\BoardService;
use App\Services\ProjectMemberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BlockedWorkItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocked_work_items_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_guests_and_inactive_users_cannot_block_or_unblock(): void
    {
        $project = Project::factory()->active()->create();
        $owner = User::factory()->developer()->create();
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $owner->id]);
        $item = WorkItem::factory()->forProject($project)->inProgress()->create();

        $blockUrl = route('projects.work-items.block', [$project, $item]);
        $unblockUrl = route('projects.work-items.unblock', [$project, $item]);

        $this->patchJson($blockUrl, [
            'blocked_reason' => 'Dependency missing.',
            'blocked_owner_id' => $owner->id,
        ])->assertUnauthorized();
        $this->patchJson($unblockUrl)->assertUnauthorized();

        $this->patch($blockUrl, [
            'blocked_reason' => 'Dependency missing.',
            'blocked_owner_id' => $owner->id,
        ])->assertRedirect(route('login'));

        $inactive = User::factory()->inactive()->admin()->create();
        $this->actingAs($inactive)->patchJson($blockUrl, [
            'blocked_reason' => 'Dependency missing.',
            'blocked_owner_id' => $owner->id,
        ])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_block_and_unblock_enforce_role_permissions_and_cross_project_isolation(): void
    {
        $admin = User::factory()->admin()->create();
        $pm = User::factory()->projectManager()->create();
        $po = User::factory()->productOwner()->create();
        $assigneeDev = User::factory()->developer()->create();
        $reporterQa = User::factory()->qa()->create();
        $peerDev = User::factory()->developer()->create();
        $outsider = User::factory()->developer()->create();

        $projectA = Project::factory()->active()->create([
            'key' => 'BLKA',
            'manager_id' => $pm->id,
            'product_owner_id' => $po->id,
            'created_by' => $pm->id,
        ]);
        $projectB = Project::factory()->active()->create(['key' => 'BLKB']);

        foreach ([$assigneeDev, $reporterQa, $peerDev] as $member) {
            ProjectMember::factory()->create(['project_id' => $projectA->id, 'user_id' => $member->id]);
        }

        $item = WorkItem::factory()->forProject($projectA)->inProgress()->assignedTo($assigneeDev)->create([
            'reporter_id' => $reporterQa->id,
        ]);
        $foreignItem = WorkItem::factory()->forProject($projectB)->inProgress()->create();

        $blockUrl = route('projects.work-items.block', [$projectA, $item]);
        $unblockUrl = route('projects.work-items.unblock', [$projectA, $item]);
        $payload = [
            'blocked_reason' => 'Waiting for test environment.',
            'blocked_owner_id' => $assigneeDev->id,
        ];

        // Peer member without assignee/reporter/lead role and outsider are forbidden.
        foreach ([$peerDev, $outsider] as $unauthorized) {
            $this->actingAs($unauthorized)->patchJson($blockUrl, $payload)->assertForbidden();
            $this->actingAs($unauthorized)->patchJson($unblockUrl)->assertForbidden();
        }

        // Cross-project URL binding returns 404.
        $this->actingAs($admin)
            ->patchJson(route('projects.work-items.block', [$projectA, $foreignItem]), $payload)
            ->assertNotFound();
        $this->actingAs($admin)
            ->patchJson(route('projects.work-items.unblock', [$projectA, $foreignItem]))
            ->assertNotFound();

        // Authorized actors (Admin, managing PM, assigned PO, assignee Dev, reporter QA) succeed.
        foreach ([$admin, $pm, $po, $assigneeDev, $reporterQa] as $authorized) {
            $this->actingAs($authorized)->patchJson($blockUrl, $payload)
                ->assertOk()
                ->assertJsonPath('is_blocked', true);

            $this->actingAs($authorized)->patchJson($unblockUrl)
                ->assertOk()
                ->assertJsonPath('is_blocked', false);
        }

        // Unauthorized peer can read drawer JSON but gets false blocking permissions.
        $this->actingAs($peerDev)->getJson(route('projects.work-items.detail', [$projectA, $item]))
            ->assertOk()
            ->assertJsonPath('permissions.can_block', false)
            ->assertJsonPath('permissions.can_unblock', false)
            ->assertJsonPath('permissions.can_start_block', false)
            ->assertJsonPath('eligible_blocked_owners', []);
    }

    public function test_block_validation_rejects_invalid_reason_owner_and_done_items(): void
    {
        $pm = User::factory()->projectManager()->create();
        $member = User::factory()->developer()->create();
        $inactiveMember = User::factory()->inactive()->qa()->create();
        $otherMember = User::factory()->developer()->create();

        $project = Project::factory()->active()->create([
            'key' => 'VAL',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        $otherProject = Project::factory()->active()->create(['key' => 'OTH']);

        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $member->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $inactiveMember->id]);
        ProjectMember::factory()->create(['project_id' => $otherProject->id, 'user_id' => $otherMember->id]);

        $item = WorkItem::factory()->forProject($project)->inProgress()->create();
        $blockUrl = route('projects.work-items.block', [$project, $item]);

        // Missing fields
        $this->actingAs($pm)->patchJson($blockUrl, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['blocked_reason', 'blocked_owner_id']);

        // Whitespace-only reason
        $this->actingAs($pm)->patchJson($blockUrl, [
            'blocked_reason' => "   \t\n  ",
            'blocked_owner_id' => $member->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['blocked_reason']);

        // Over 1000 chars
        $this->actingAs($pm)->patchJson($blockUrl, [
            'blocked_reason' => str_repeat('a', 1001),
            'blocked_owner_id' => $member->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['blocked_reason']);

        // Ineligible owners: inactive, cross-project, non-existent
        foreach ([$inactiveMember->id, $otherMember->id, 999999] as $invalidOwner) {
            $this->actingAs($pm)->patchJson($blockUrl, [
                'blocked_reason' => 'Valid reason.',
                'blocked_owner_id' => $invalidOwner,
            ])->assertUnprocessable()->assertJsonValidationErrors(['blocked_owner_id']);
        }

        // Done item cannot be newly blocked.
        $doneItem = WorkItem::factory()->forProject($project)->done()->create();
        $this->actingAs($pm)->patchJson(route('projects.work-items.block', [$project, $doneItem]), [
            'blocked_reason' => 'Late blocker.',
            'blocked_owner_id' => $member->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['blocked_reason']);

        // Pre-existing blocked Done item can still be edited and unblocked.
        $doneItem->forceFill([
            'is_blocked' => true,
            'blocked_reason' => 'Legacy sign-off hold.',
            'blocked_owner_id' => $member->id,
            'blocked_at' => Carbon::parse('2027-01-05 09:00:00', 'Asia/Phnom_Penh'),
        ])->save();

        $this->actingAs($pm)->patchJson(route('projects.work-items.block', [$project, $doneItem]), [
            'blocked_reason' => 'Updated sign-off hold.',
            'blocked_owner_id' => $member->id,
        ])->assertOk()->assertJsonPath('item.blocked_reason', 'Updated sign-off hold.');

        $this->actingAs($pm)->patchJson(route('projects.work-items.unblock', [$project, $doneItem]))
            ->assertOk()
            ->assertJsonPath('is_blocked', false);

        // Non-JSON form validation populates blockItem error bag for modal auto-open.
        $this->actingAs($pm)
            ->from(route('projects.work-items.show', [$project, $item]))
            ->patch($blockUrl, [
                'blocked_reason' => '',
                'blocked_owner_id' => '',
            ])
            ->assertRedirect(route('projects.work-items.show', [$project, $item]))
            ->assertSessionHasErrorsIn('blockItem', ['blocked_reason', 'blocked_owner_id']);
    }

    public function test_block_edit_preserves_timestamp_and_transitions_stay_independent(): void
    {
        $pm = User::factory()->projectManager()->create();
        $ownerA = User::factory()->developer()->create(['name' => 'Ethan Parker']);
        $ownerB = User::factory()->qa()->create(['name' => 'Olivia Davis']);

        $project = Project::factory()->active()->create([
            'key' => 'TRN',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $ownerA->id]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $ownerB->id]);

        $item = WorkItem::factory()->forProject($project)->inProgress()->create([
            'started_at' => Carbon::parse('2027-01-01 09:00:00', 'Asia/Phnom_Penh'),
            'status_changed_at' => Carbon::parse('2027-01-01 09:00:00', 'Asia/Phnom_Penh'),
        ]);

        // Block on Tuesday 2027-01-05 09:00 +07
        Carbon::setTestNow(Carbon::parse('2027-01-05 09:00:00', 'Asia/Phnom_Penh'));
        try {
            $blockResp = $this->actingAs($pm)->patchJson(route('projects.work-items.block', [$project, $item]), [
                'blocked_reason' => 'Waiting for DB schema.',
                'blocked_owner_id' => $ownerA->id,
            ]);
            $blockResp->assertOk()
                ->assertJsonPath('is_blocked', true)
                ->assertJsonPath('was_already_blocked', false)
                ->assertJsonPath('blocked_count', 1)
                ->assertJsonPath('item.blocked_at', '2027-01-05 09:00')
                ->assertJsonPath('item.blocked_owner.name', 'Ethan Parker')
                ->assertJsonPath('item.blocked_age.days', 0)
                ->assertJsonPath('item.blocked_age.state', 'blocked');

            // No status history created and status_changed_at untouched.
            $this->assertDatabaseCount('status_histories', 0);
            $this->assertSame('2027-01-01 09:00', $item->fresh()->status_changed_at?->format('Y-m-d H:i'));

            // Move to Monday 2027-01-11 10:00 +07 (4 working days blocked -> critical).
            Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Asia/Phnom_Penh'));

            // Edit blocking details: original blocked_at preserved, still 4d critical!
            $editResp = $this->actingAs($pm)->patchJson(route('projects.work-items.block', [$project, $item]), [
                'blocked_reason' => 'Still waiting on DBA approval.',
                'blocked_owner_id' => $ownerB->id,
            ]);
            $editResp->assertOk()
                ->assertJsonPath('was_already_blocked', true)
                ->assertJsonPath('item.blocked_at', '2027-01-05 09:00')
                ->assertJsonPath('item.blocked_owner.name', 'Olivia Davis')
                ->assertJsonPath('item.blocked_age.days', 4)
                ->assertJsonPath('item.blocked_age.state', 'critical')
                ->assertJsonPath('item.blocked_age.exceeds_attention_threshold', true);

            // Transition blocked card In Progress -> Review: allowed, WIP counts it,
            // card age resets to 0d, status_histories increments, blocked metadata persists!
            $moveResp = $this->actingAs($pm)->patchJson(route('projects.work-items.transition', [$project, $item]), [
                'from_status' => WorkItemStatus::InProgress->value,
                'to_status' => WorkItemStatus::Review->value,
                'position' => 0,
            ]);
            $moveResp->assertOk()
                ->assertJsonPath('summary.review', 1)
                ->assertJsonPath('summary.blocked', 1)
                ->assertJsonPath('wip.review.count', 1)
                ->assertJsonPath('item.card_age.days', 0)
                ->assertJsonPath('item.is_blocked', true)
                ->assertJsonPath('item.blocked_at', '2027-01-05 09:00')
                ->assertJsonPath('item.blocked_reason', 'Still waiting on DBA approval.')
                ->assertJsonPath('item.blocked_age.days', 4)
                ->assertJsonPath('item.blocked_age.state', 'critical');

            $this->assertDatabaseCount('status_histories', 1);

            // Active blocked ownership blocks member removal; unblocking allows removal.
            $membership = ProjectMember::query()
                ->where('project_id', $project->id)
                ->where('user_id', $ownerB->id)
                ->firstOrFail();

            try {
                app(ProjectMemberService::class)->removeMember($project, $membership);
                $this->fail('Expected ValidationException when removing active blocked owner.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('member', $exception->errors());
            }

            $this->actingAs($pm)->patchJson(route('projects.work-items.unblock', [$project, $item]))
                ->assertOk()
                ->assertJsonPath('is_blocked', false)
                ->assertJsonPath('blocked_count', 0)
                ->assertJsonPath('item.blocked_reason', null)
                ->assertJsonPath('item.blocked_owner', null)
                ->assertJsonPath('item.blocked_at', null)
                ->assertJsonPath('item.blocked_age', null);

            $removedName = app(ProjectMemberService::class)->removeMember($project, $membership);
            $this->assertSame('Olivia Davis', $removedName);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_board_backlog_drawer_and_show_render_blocked_indicators_xss_safe_and_critical_state(): void
    {
        $pm = User::factory()->projectManager()->create();
        $owner = User::factory()->developer()->create(['name' => 'Ethan Parker']);
        $project = Project::factory()->active()->create([
            'key' => 'UIB',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $owner->id]);

        Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Asia/Phnom_Penh')); // Monday
        try {
            $epic = WorkItem::factory()->forProject($project)->epic()->inProgress()->create([
                'title' => 'Blocked Core Epic',
                'is_blocked' => true,
                'blocked_reason' => 'Epic waiting on legal sign-off.',
                'blocked_owner_id' => $owner->id,
                'blocked_at' => Carbon::parse('2027-01-06 09:00:00', 'Asia/Phnom_Penh'), // 3d -> non-critical
            ]);

            $story = WorkItem::factory()->forProject($project)->story()->inProgress()->withParent($epic)->create([
                'title' => 'Critical Blocked Story',
                'is_blocked' => true,
                'blocked_reason' => '<script>alert("xss")</script> Vendor outage.',
                'blocked_owner_id' => $owner->id,
                'blocked_at' => Carbon::parse('2027-01-05 09:00:00', 'Asia/Phnom_Penh'), // 4d -> critical
            ]);

            // Single-project Board
            $boardResp = $this->actingAs($pm)->get(route('board.index', ['project' => 'UIB']));
            $boardResp->assertOk()
                ->assertSee('data-blocked-badge', false)
                ->assertSee('data-blocked-state="blocked"', false)
                ->assertSee('data-blocked-state="critical"', false)
                ->assertSee('Blocked 3d')
                ->assertSee('Blocked 4d')
                ->assertSee('2 blocked')
                ->assertSee('data-board-scope="project"', false)
                ->assertSee('data-board-blocked-summary', false)
                ->assertSee('data-board-blocked-text', false)
                ->assertSee('data-board-total-meta', false)
                ->assertSee('data-stat-description', false)
                ->assertSee('data-drawer-blocking-section', false)
                ->assertDontSee('<script>alert("xss")</script>', false)
                ->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false)
                ->assertDontSee("\u{2014}")
                ->assertDontSee("\u{2013}");

            // Confirm blocked indicator sits under Total Items while Done stays "Completed".
            $boardHtml = $boardResp->getContent();
            $this->assertSame(
                1,
                preg_match('/<div[^>]*data-board-summary-card="total".*?<\/div>\s*<div[^>]*data-board-summary-card="todo"/s', $boardHtml, $totalCardMatch)
            );
            $this->assertStringContainsString('data-board-blocked-summary', $totalCardMatch[0]);
            $this->assertStringContainsString('data-board-scope="project"', $totalCardMatch[0]);
            $this->assertStringContainsString('2 blocked', $totalCardMatch[0]);
            $this->assertStringContainsString('total pt', $totalCardMatch[0]);
            $this->assertSame(
                1,
                preg_match('/<div[^>]*data-board-summary-card="done".*?<\/section>|<div[^>]*data-board-summary-card="done".*?Completed<\/p>\s*<\/div>/s', $boardHtml, $doneCardMatch)
            );
            $this->assertStringContainsString('Completed', $doneCardMatch[0]);
            $this->assertStringNotContainsString('data-board-blocked-summary', $doneCardMatch[0]);
            $this->assertStringNotContainsString('2 blocked', $doneCardMatch[0]);

            // All Accessible Projects Board
            $this->actingAs($pm)->get(route('board.index'))
                ->assertOk()
                ->assertSee('data-board-scope="all"', false)
                ->assertSee('data-board-blocked-summary', false)
                ->assertSee('Blocked 3d')
                ->assertSee('Blocked 4d');

            // Zero blocked items keeps the Total Items blocked indicator hidden.
            $zeroProject = Project::factory()->active()->create([
                'key' => 'ZRO',
                'manager_id' => $pm->id,
                'created_by' => $pm->id,
            ]);
            WorkItem::factory()->forProject($zeroProject)->todo()->create(['story_points' => 5]);
            $zeroHtml = $this->actingAs($pm)->get(route('board.index', ['project' => 'ZRO']))
                ->assertOk()
                ->assertSee('5 total pt')
                ->assertSee('Completed')
                ->getContent();
            $this->assertSame(
                1,
                preg_match('/<span[^>]*data-board-blocked-summary[^>]*>/s', $zeroHtml, $zeroBlockedSpan)
            );
            $this->assertStringContainsString('hidden', $zeroBlockedSpan[0]);
            $this->assertStringNotContainsString('inline-flex', $zeroBlockedSpan[0]);

            // Backlog (Epic header + child row)
            $backlogResp = $this->actingAs($pm)->get(route('backlog.index', ['project' => 'UIB']));
            $backlogResp->assertOk()
                ->assertSee('data-blocked-badge-slot="'.$epic->id.'"', false)
                ->assertSee('data-blocked-badge-slot="'.$story->id.'"', false)
                ->assertSee('Blocked 3d')
                ->assertSee('Blocked 4d')
                ->assertDontSee('<script>alert("xss")</script>', false)
                ->assertDontSee("\u{2014}")
                ->assertDontSee("\u{2013}");

            // Full Work Item Detail Page (critical story)
            $this->actingAs($pm)->get(route('projects.work-items.show', [$project, $story]))
                ->assertOk()
                ->assertSee('data-detail-header-blocked-badge', false)
                ->assertSee('data-detail-blocked-alert', false)
                ->assertSee('Over 3 working days')
                ->assertSee('4 working days')
                ->assertSee('Ethan Parker')
                ->assertSee('Edit Block')
                ->assertSee('Unblock')
                ->assertDontSee('<script>alert("xss")</script>', false)
                ->assertDontSee("\u{2014}")
                ->assertDontSee("\u{2013}");

            // Full Work Item Detail Page (3d Epic is NOT critical)
            $this->actingAs($pm)->get(route('projects.work-items.show', [$project, $epic]))
                ->assertOk()
                ->assertSee('data-detail-blocked-alert', false)
                ->assertSee('data-blocked-state="blocked"', false)
                ->assertSee('3 working days')
                ->assertDontSee('Over 3 working days');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_blocked_items_add_no_n_plus_one_queries_on_board_or_backlog(): void
    {
        $pm = User::factory()->projectManager()->create();
        $owner = User::factory()->developer()->create();
        $project = Project::factory()->active()->create([
            'key' => 'N1B',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $owner->id]);

        app(BoardService::class)->ensureDefaultColumns($project);

        WorkItem::factory()->forProject($project)->inProgress()->count(2)->create([
            'is_blocked' => true,
            'blocked_reason' => 'Shared blocker.',
            'blocked_owner_id' => $owner->id,
            'blocked_at' => now(),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('board.index', ['project' => 'N1B']))->assertOk();
        $boardWithTwo = count(DB::getQueryLog());
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('backlog.index', ['project' => 'N1B']))->assertOk();
        $backlogWithTwo = count(DB::getQueryLog());
        DB::disableQueryLog();

        WorkItem::factory()->forProject($project)->inProgress()->count(10)->create([
            'is_blocked' => true,
            'blocked_reason' => 'Shared blocker.',
            'blocked_owner_id' => $owner->id,
            'blocked_at' => now(),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('board.index', ['project' => 'N1B']))->assertOk();
        $boardWithTwelve = count(DB::getQueryLog());
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('backlog.index', ['project' => 'N1B']))->assertOk();
        $backlogWithTwelve = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($boardWithTwo, $boardWithTwelve, 'Expected constant Board query count.');
        $this->assertSame($backlogWithTwo, $backlogWithTwelve, 'Expected constant Backlog query count.');
    }
}
