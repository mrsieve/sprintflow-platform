<?php

namespace Tests\Feature;

use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\BoardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BoardCardAgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_card_age_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_board_renders_card_age_badges_thresholds_tooltips_and_keeps_done_neutral(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->lite()->active()->create([
            'key' => 'AGE',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        // Test at Monday 2027-01-11 10:00 Asia/Phnom_Penh
        Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Asia/Phnom_Penh'));
        try {
            $fresh = WorkItem::factory()->forProject($project)->todo()->create([
                'title' => 'Fresh Todo Card',
                'status_changed_at' => Carbon::parse('2027-01-11 08:00:00', 'Asia/Phnom_Penh'), // 0d -> neutral
            ]);
            $twoDay = WorkItem::factory()->forProject($project)->todo()->create([
                'title' => 'Two Day Card',
                'status_changed_at' => Carbon::parse('2027-01-07 09:00:00', 'Asia/Phnom_Penh'), // Thu -> Mon = 2d -> neutral
            ]);
            $threeDay = WorkItem::factory()->forProject($project)->inProgress()->create([
                'title' => 'Warning Aging Card',
                'status_changed_at' => Carbon::parse('2027-01-06 09:00:00', 'Asia/Phnom_Penh'), // Wed -> Mon = 3d -> warning
            ]);
            $sixDay = WorkItem::factory()->forProject($project)->review()->create([
                'title' => 'Stale Review Card',
                'status_changed_at' => Carbon::parse('2027-01-01 09:00:00', 'Asia/Phnom_Penh'), // Prev Fri -> Mon = 6d -> critical
            ]);
            $doneOld = WorkItem::factory()->forProject($project)->done()->create([
                'title' => 'Old Completed Card',
                'status_changed_at' => Carbon::parse('2026-12-25 09:00:00', 'Asia/Phnom_Penh'), // 11d -> neutral for Done
                'done_at' => Carbon::parse('2026-12-25 09:00:00', 'Asia/Phnom_Penh'),
            ]);

            $response = $this->actingAs($pm)->get(route('board.index', ['project' => 'AGE']));
            $response->assertOk()
                ->assertSee('data-card-age', false)
                ->assertSee('data-card-age-state="neutral"', false)
                ->assertSee('data-card-age-state="warning"', false)
                ->assertSee('data-card-age-state="critical"', false)
                ->assertSee('Status: To Do for 0 working days (since 2027-01-11 08:00, weekends excluded)')
                ->assertSee('Status: To Do for 2 working days (since 2027-01-07 09:00, weekends excluded)')
                ->assertSee('Status: In Progress for 3 working days (since 2027-01-06 09:00, weekends excluded)')
                ->assertSee('Status: Review for 6 working days (since 2027-01-01 09:00, weekends excluded)')
                ->assertSee('Status age: 3 working days (In Progress), since 2027-01-06 09:00, weekends excluded')
                ->assertDontSee("\u{2014}")
                ->assertDontSee("\u{2013}");

            $cardAges = $response->viewData('cardAges');
            $this->assertSame('neutral', $cardAges[$fresh->id]['state']);
            $this->assertSame('0d', $cardAges[$fresh->id]['label']);
            $this->assertSame('neutral', $cardAges[$twoDay->id]['state']);
            $this->assertSame('2d', $cardAges[$twoDay->id]['label']);
            $this->assertSame('warning', $cardAges[$threeDay->id]['state']);
            $this->assertSame('3d', $cardAges[$threeDay->id]['label']);
            $this->assertSame('critical', $cardAges[$sixDay->id]['state']);
            $this->assertSame('6d', $cardAges[$sixDay->id]['label']);
            $this->assertSame('neutral', $cardAges[$doneOld->id]['state']);
            $this->assertGreaterThanOrEqual(10, $cardAges[$doneOld->id]['days']);

            // Confirm Lite sprint hiding and WIP badges remain intact.
            $navItems = collect($response->viewData('navigationGroups'))
                ->flatMap(fn (array $group) => $group['items']);
            $this->assertNull($navItems->firstWhere('key', 'sprints'));
            $response->assertSee('WIP 1/5')->assertSee('WIP 1/3');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_board_card_age_rolls_over_weekends_and_respects_app_timezone(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'WKD',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        // Friday 2027-01-08 23:00 Asia/Phnom_Penh (= 16:00 UTC)
        $item = WorkItem::factory()->forProject($project)->inProgress()->create([
            'status_changed_at' => Carbon::parse('2027-01-08 16:00:00', 'UTC'),
        ]);

        try {
            // Saturday morning local -> 0d
            Carbon::setTestNow(Carbon::parse('2027-01-09 09:00:00', 'Asia/Phnom_Penh'));
            $satResponse = $this->actingAs($pm)->get(route('board.index', ['project' => 'WKD']));
            $satResponse->assertOk();
            $this->assertSame(0, $satResponse->viewData('cardAges')[$item->id]['days']);

            // Sunday night 23:55 local -> still 0d
            Carbon::setTestNow(Carbon::parse('2027-01-10 23:55:00', 'Asia/Phnom_Penh'));
            $sunResponse = $this->actingAs($pm)->get(route('board.index', ['project' => 'WKD']));
            $sunResponse->assertOk();
            $this->assertSame(0, $sunResponse->viewData('cardAges')[$item->id]['days']);

            // Monday 00:05 local (Sunday 17:05 UTC) -> 1d in Asia/Phnom_Penh
            Carbon::setTestNow(Carbon::parse('2027-01-10 17:05:00', 'UTC'));
            $monResponse = $this->actingAs($pm)->get(route('board.index', ['project' => 'WKD']));
            $monResponse->assertOk();
            $this->assertSame(1, $monResponse->viewData('cardAges')[$item->id]['days']);
            $this->assertSame('1 working day', $monResponse->viewData('cardAges')[$item->id]['long_label']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cross_column_move_and_reopen_reset_card_age_while_same_column_reorder_preserves_it(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'RST',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        $originalStartedAt = Carbon::parse('2027-01-01 09:00:00', 'Asia/Phnom_Penh');
        $oldChangedAt = Carbon::parse('2027-01-01 09:00:00', 'Asia/Phnom_Penh');

        $agedA = WorkItem::factory()->forProject($project)->inProgress()->create([
            'started_at' => $originalStartedAt,
            'status_changed_at' => $oldChangedAt,
            'board_position' => 0,
        ]);
        $agedB = WorkItem::factory()->forProject($project)->inProgress()->create([
            'started_at' => $originalStartedAt,
            'status_changed_at' => $oldChangedAt,
            'board_position' => 1,
        ]);

        Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Asia/Phnom_Penh')); // Monday: 6 working days since Jan 1
        try {
            // Confirm initial aged state is 6d critical.
            $initial = $this->actingAs($pm)->getJson(route('projects.work-items.detail', [$project, $agedA]));
            $initial->assertOk()
                ->assertJsonPath('card_age.days', 6)
                ->assertJsonPath('card_age.state', 'critical');

            // Same-column reorder preserves status_changed_at and card age (still 6d critical).
            $reorder = $this->actingAs($pm)
                ->patchJson(route('projects.work-items.transition', [$project, $agedB]), [
                    'from_status' => WorkItemStatus::InProgress->value,
                    'to_status' => WorkItemStatus::InProgress->value,
                    'position' => 0,
                ]);
            $reorder->assertOk()
                ->assertJsonPath('status_changed', false)
                ->assertJsonPath('item.card_age.days', 6)
                ->assertJsonPath('item.card_age.state', 'critical');

            $this->assertSame(
                '2027-01-01 09:00:00',
                $agedB->fresh()->status_changed_at?->format('Y-m-d H:i:s')
            );

            // Stale 409 transition must not reset status_changed_at or card age.
            $this->actingAs($pm)
                ->patchJson(route('projects.work-items.transition', [$project, $agedA]), [
                    'from_status' => WorkItemStatus::Todo->value,
                    'to_status' => WorkItemStatus::Review->value,
                    'position' => 0,
                ])
                ->assertStatus(409);

            $this->assertSame(
                '2027-01-01 09:00:00',
                $agedA->fresh()->status_changed_at?->format('Y-m-d H:i:s')
            );

            // Cross-column move In Progress -> Review resets age to 0d neutral and keeps original started_at.
            $move = $this->actingAs($pm)
                ->patchJson(route('projects.work-items.transition', [$project, $agedA]), [
                    'from_status' => WorkItemStatus::InProgress->value,
                    'to_status' => WorkItemStatus::Review->value,
                    'position' => 0,
                ]);
            $move->assertOk()
                ->assertJsonPath('status_changed', true)
                ->assertJsonPath('item.card_age.days', 0)
                ->assertJsonPath('item.card_age.label', '0d')
                ->assertJsonPath('item.card_age.long_label', '0 working days')
                ->assertJsonPath('item.card_age.state', 'neutral');

            $this->assertSame(
                '2027-01-01 09:00',
                $agedA->fresh()->started_at?->format('Y-m-d H:i')
            );
            $this->assertDatabaseCount('status_histories', 1);

            // Move to Done, advance 5 working days (Mon Jan 11 -> Mon Jan 18 = 5 working days), confirm neutral.
            $this->actingAs($pm)
                ->patchJson(route('projects.work-items.transition', [$project, $agedA]), [
                    'from_status' => WorkItemStatus::Review->value,
                    'to_status' => WorkItemStatus::Done->value,
                    'position' => 0,
                ])
                ->assertOk()
                ->assertJsonPath('item.card_age.days', 0)
                ->assertJsonPath('item.card_age.state', 'neutral');

            Carbon::setTestNow(Carbon::parse('2027-01-18 09:30:00', 'Asia/Phnom_Penh'));
            $doneDetail = $this->actingAs($pm)->getJson(route('projects.work-items.detail', [$project, $agedA]));
            $doneDetail->assertOk()
                ->assertJsonPath('card_age.days', 5)
                ->assertJsonPath('card_age.state', 'neutral');

            // Reopen Done -> In Progress resets age to 0d neutral, clears done_at, increments reopened_count.
            $reopen = $this->actingAs($pm)
                ->patchJson(route('projects.work-items.transition', [$project, $agedA]), [
                    'from_status' => WorkItemStatus::Done->value,
                    'to_status' => WorkItemStatus::InProgress->value,
                    'position' => 0,
                ]);
            $reopen->assertOk()
                ->assertJsonPath('item.reopened_count', 1)
                ->assertJsonPath('item.done_at', null)
                ->assertJsonPath('item.card_age.days', 0)
                ->assertJsonPath('item.card_age.state', 'neutral');

            $this->assertSame(
                '2027-01-01 09:00',
                $agedA->fresh()->started_at?->format('Y-m-d H:i')
            );
            $this->assertDatabaseCount('status_histories', 3);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_drawer_and_show_page_display_status_age_and_enforce_authorization(): void
    {
        $pm = User::factory()->projectManager()->create();
        $dev = User::factory()->developer()->create();
        $outsider = User::factory()->developer()->create();

        $project = Project::factory()->active()->create([
            'key' => 'DTL',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);
        ProjectMember::factory()->create(['project_id' => $project->id, 'user_id' => $dev->id]);

        Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Asia/Phnom_Penh'));
        try {
            $item = WorkItem::factory()->forProject($project)->inProgress()->create([
                'status_changed_at' => Carbon::parse('2027-01-05 09:00:00', 'Asia/Phnom_Penh'), // Tue -> Mon = 4d warning
            ]);

            // Board includes live sync hook and state binding for drawer status changes.
            $this->actingAs($pm)->get(route('board.index', ['project' => 'DTL']))
                ->assertOk()
                ->assertSee('board-card-age-updated', false)
                ->assertSee('data-drawer-card-age', false)
                ->assertSee(':data-card-age-state="item?.card_age?.state"', false)
                ->assertSee('Status Age');

            // Authorized member can read card_age from detail JSON.
            $this->actingAs($dev)->getJson(route('projects.work-items.detail', [$project, $item]))
                ->assertOk()
                ->assertJsonPath('card_age.days', 4)
                ->assertJsonPath('card_age.label', '4d')
                ->assertJsonPath('card_age.long_label', '4 working days')
                ->assertJsonPath('card_age.state', 'warning')
                ->assertJsonPath('card_age.since', '2027-01-05 09:00');

            // Full work item detail page renders Status Age with tooltip and accessible label.
            $this->actingAs($dev)->get(route('projects.work-items.show', [$project, $item]))
                ->assertOk()
                ->assertSee('Status Age')
                ->assertSee('data-detail-card-age', false)
                ->assertSee('data-card-age-state="warning"', false)
                ->assertSee('4 working days')
                ->assertSee('Status: In Progress for 4 working days (since 2027-01-05 09:00, weekends excluded)')
                ->assertDontSee("\u{2014}")
                ->assertDontSee("\u{2013}");

            // Unauthorized outsider is blocked from detail JSON and show page.
            $this->actingAs($outsider)->getJson(route('projects.work-items.detail', [$project, $item]))
                ->assertForbidden();
            $this->actingAs($outsider)->get(route('projects.work-items.show', [$project, $item]))
                ->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_board_card_age_adds_no_n_plus_one_or_status_history_queries(): void
    {
        $pm = User::factory()->projectManager()->create();
        $project = Project::factory()->active()->create([
            'key' => 'PRF',
            'manager_id' => $pm->id,
            'created_by' => $pm->id,
        ]);

        // Provision default columns before measuring so lazy SF-205 column creation
        // does not inflate the first request's query count.
        app(BoardService::class)->ensureDefaultColumns($project);

        WorkItem::factory()->forProject($project)->inProgress()->count(2)->create();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('board.index', ['project' => 'PRF']))->assertOk();
        $queriesWithTwo = DB::getQueryLog();
        DB::disableQueryLog();

        WorkItem::factory()->forProject($project)->inProgress()->count(10)->create();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($pm)->get(route('board.index', ['project' => 'PRF']))->assertOk();
        $queriesWithTwelve = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(
            count($queriesWithTwo),
            count($queriesWithTwelve),
            'Expected board query count to remain constant when card count grows from 2 to 12.'
        );

        foreach ($queriesWithTwelve as $entry) {
            $this->assertStringNotContainsString('status_histories', $entry['query']);
        }
    }

    public function test_all_accessible_projects_board_renders_card_ages_for_authorized_items_only(): void
    {
        $dev = User::factory()->developer()->create();
        $otherManager = User::factory()->projectManager()->create();

        $alpha = Project::factory()->active()->create([
            'key' => 'ALP',
            'manager_id' => $otherManager->id,
            'created_by' => $otherManager->id,
        ]);
        $beta = Project::factory()->active()->create([
            'key' => 'BET',
            'manager_id' => $otherManager->id,
            'created_by' => $otherManager->id,
        ]);
        $secret = Project::factory()->active()->create([
            'key' => 'SEC',
            'manager_id' => $otherManager->id,
            'created_by' => $otherManager->id,
        ]);

        ProjectMember::factory()->create(['project_id' => $alpha->id, 'user_id' => $dev->id]);
        ProjectMember::factory()->create(['project_id' => $beta->id, 'user_id' => $dev->id]);

        Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Asia/Phnom_Penh')); // Monday
        try {
            $alphaItem = WorkItem::factory()->forProject($alpha)->inProgress()->create([
                'title' => 'Alpha Aging Item',
                'status_changed_at' => Carbon::parse('2027-01-06 09:00:00', 'Asia/Phnom_Penh'), // Wed -> Mon = 3d warning
            ]);
            $betaItem = WorkItem::factory()->forProject($beta)->review()->create([
                'title' => 'Beta Critical Item',
                'status_changed_at' => Carbon::parse('2027-01-01 09:00:00', 'Asia/Phnom_Penh'), // Prev Fri -> Mon = 6d critical
            ]);
            $secretItem = WorkItem::factory()->forProject($secret)->inProgress()->create([
                'title' => 'Hidden Secret Aging Item',
                'status_changed_at' => Carbon::parse('2026-12-25 09:00:00', 'Asia/Phnom_Penh'),
            ]);

            $response = $this->actingAs($dev)->get(route('board.index'));
            $response->assertOk()
                ->assertSee('Alpha Aging Item')
                ->assertSee('Beta Critical Item')
                ->assertDontSee('Hidden Secret Aging Item')
                ->assertSee('data-card-age', false)
                ->assertSee('data-card-age-state="warning"', false)
                ->assertSee('data-card-age-state="critical"', false)
                ->assertSee('Status: In Progress for 3 working days (since 2027-01-06 09:00, weekends excluded)')
                ->assertSee('Status: Review for 6 working days (since 2027-01-01 09:00, weekends excluded)')
                ->assertDontSee("\u{2014}")
                ->assertDontSee("\u{2013}");

            $cardAges = $response->viewData('cardAges');
            $this->assertArrayHasKey($alphaItem->id, $cardAges);
            $this->assertArrayHasKey($betaItem->id, $cardAges);
            $this->assertArrayNotHasKey($secretItem->id, $cardAges);

            $this->assertSame('3d', $cardAges[$alphaItem->id]['label']);
            $this->assertSame('warning', $cardAges[$alphaItem->id]['state']);
            $this->assertSame('6d', $cardAges[$betaItem->id]['label']);
            $this->assertSame('critical', $cardAges[$betaItem->id]['state']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
