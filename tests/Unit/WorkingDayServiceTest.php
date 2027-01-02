<?php

namespace Tests\Unit;

use App\Enums\WorkItemStatus;
use App\Models\Project;
use App\Models\WorkItem;
use App\Services\WorkingDayService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkingDayServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_working_day_service_tests_use_isolated_sqlite_database(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_count_working_days_handles_same_day_weekdays_and_weekend_boundaries(): void
    {
        $service = app(WorkingDayService::class);
        $tz = 'Asia/Phnom_Penh';

        $cases = [
            // Same day
            ['2027-01-04 08:00:00', '2027-01-04 17:30:00', 0],
            // Across local midnight
            ['2027-01-04 23:55:00', '2027-01-05 00:05:00', 1],
            // Weekdays within same week
            ['2027-01-04 09:00:00', '2027-01-08 17:00:00', 4], // Mon -> Fri
            // Mon -> Sat / Sun / next Mon
            ['2027-01-04 09:00:00', '2027-01-09 10:00:00', 4], // Mon -> Sat
            ['2027-01-04 09:00:00', '2027-01-10 18:00:00', 4], // Mon -> Sun
            ['2027-01-04 09:00:00', '2027-01-11 09:00:00', 5], // Mon -> Mon
            // Fri -> Sat / Sun / Mon / Tue
            ['2027-01-08 17:00:00', '2027-01-09 09:00:00', 0], // Fri -> Sat
            ['2027-01-08 17:00:00', '2027-01-10 23:59:59', 0], // Fri -> Sun
            ['2027-01-08 17:00:00', '2027-01-11 08:00:00', 1], // Fri -> Mon
            ['2027-01-08 17:00:00', '2027-01-12 08:00:00', 2], // Fri -> Tue
            // Weekend starts
            ['2027-01-09 11:00:00', '2027-01-10 15:00:00', 0], // Sat -> Sun
            ['2027-01-09 11:00:00', '2027-01-11 09:00:00', 1], // Sat -> Mon
            ['2027-01-10 11:00:00', '2027-01-11 09:00:00', 1], // Sun -> Mon
            ['2027-01-09 11:00:00', '2027-01-12 09:00:00', 2], // Sat -> Tue
            // Multiple full weeks
            ['2027-01-08 09:00:00', '2027-01-15 09:00:00', 5], // Fri -> next Fri
            ['2027-01-08 09:00:00', '2027-01-18 09:00:00', 6], // Fri -> Mon after next week
            ['2027-01-04 09:00:00', '2027-01-25 09:00:00', 15], // 3 full weeks
        ];

        foreach ($cases as [$from, $to, $expected]) {
            $result = $service->countWorkingDays(
                CarbonImmutable::parse($from, $tz),
                CarbonImmutable::parse($to, $tz)
            );
            $this->assertSame($expected, $result, "Failed asserting working days from {$from} to {$to}");
        }
    }

    public function test_count_working_days_handles_month_year_and_leap_year_boundaries(): void
    {
        $service = app(WorkingDayService::class);
        $tz = 'Asia/Phnom_Penh';

        // Month boundary: Jan 29 (Fri) -> Feb 2 (Tue) = Mon Feb 1, Tue Feb 2 => 2
        $this->assertSame(
            2,
            $service->countWorkingDays(
                CarbonImmutable::parse('2027-01-29 10:00:00', $tz),
                CarbonImmutable::parse('2027-02-02 10:00:00', $tz)
            )
        );

        // Year boundary: Dec 31 2026 (Thu) -> Jan 4 2027 (Mon) = Fri Jan 1, Mon Jan 4 => 2
        $this->assertSame(
            2,
            $service->countWorkingDays(
                CarbonImmutable::parse('2026-12-31 16:00:00', $tz),
                CarbonImmutable::parse('2027-01-04 09:00:00', $tz)
            )
        );

        // Leap year 2024: Feb 28 (Wed) -> Mar 1 (Fri) includes Thu Feb 29 => 2
        $this->assertSame(
            2,
            $service->countWorkingDays(
                CarbonImmutable::parse('2024-02-28 09:00:00', $tz),
                CarbonImmutable::parse('2024-03-01 09:00:00', $tz)
            )
        );

        // Leap year 2028: Feb 28 (Mon) -> Mar 1 (Wed) includes Tue Feb 29 => 2
        $this->assertSame(
            2,
            $service->countWorkingDays(
                CarbonImmutable::parse('2028-02-28 09:00:00', $tz),
                CarbonImmutable::parse('2028-03-01 09:00:00', $tz)
            )
        );

        // Non-leap year 2027: Feb 26 (Fri) -> Mar 1 (Mon) skips Sat/Sun => 1
        $this->assertSame(
            1,
            $service->countWorkingDays(
                CarbonImmutable::parse('2027-02-26 09:00:00', $tz),
                CarbonImmutable::parse('2027-03-01 09:00:00', $tz)
            )
        );
    }

    public function test_count_working_days_matches_day_by_day_reference_loop_across_multi_week_spans(): void
    {
        $service = app(WorkingDayService::class);
        $tz = 'Asia/Phnom_Penh';
        $reference = CarbonImmutable::parse('2027-01-01 09:00:00', $tz);

        for ($startOffset = 0; $startOffset < 10; $startOffset++) {
            $start = $reference->addDays($startOffset);
            for ($length = 0; $length <= 35; $length++) {
                $end = $start->addDays($length);

                $expected = 0;
                $cursor = $start->startOfDay()->addDay();
                $endDay = $end->startOfDay();
                while ($cursor->lessThanOrEqualTo($endDay)) {
                    if ($cursor->dayOfWeekIso <= 5) {
                        $expected++;
                    }
                    $cursor = $cursor->addDay();
                }

                $this->assertSame(
                    $expected,
                    $service->countWorkingDays($start, $end),
                    "Mismatch for start={$start->toDateString()} end={$end->toDateString()}"
                );
            }
        }
    }

    public function test_count_working_days_respects_asia_phnom_penh_timezone_boundaries(): void
    {
        $service = app(WorkingDayService::class);
        $this->assertSame('Asia/Phnom_Penh', $service->timezone());

        // 2027-01-05 18:00 UTC = 2027-01-06 01:00 Asia/Phnom_Penh (same local Wed as 02:00 UTC = 09:00 +07)
        $this->assertSame(
            0,
            $service->countWorkingDays(
                CarbonImmutable::parse('2027-01-05 18:00:00', 'UTC'),
                CarbonImmutable::parse('2027-01-06 02:00:00', 'UTC')
            )
        );

        // 2027-01-05 16:00 UTC = 2027-01-05 23:00 +07 (Tue) -> 2027-01-05 18:00 UTC = 2027-01-06 01:00 +07 (Wed) => 1
        $this->assertSame(
            1,
            $service->countWorkingDays(
                CarbonImmutable::parse('2027-01-05 16:00:00', 'UTC'),
                CarbonImmutable::parse('2027-01-05 18:00:00', 'UTC')
            )
        );

        // Weekend rollover in UTC+7: Fri 2027-01-08 16:59 UTC (Fri 23:59 +07) vs Sat 2027-01-09 02:00 UTC (Sat 09:00 +07) => 0
        $this->assertSame(
            0,
            $service->countWorkingDays(
                CarbonImmutable::parse('2027-01-08 16:59:00', 'UTC'),
                CarbonImmutable::parse('2027-01-09 02:00:00', 'UTC')
            )
        );

        // Sun 2027-01-10 17:00 UTC = Mon 2027-01-11 00:00 +07 => Fri 23:59 +07 to Mon 00:00 +07 => 1
        $this->assertSame(
            1,
            $service->countWorkingDays(
                CarbonImmutable::parse('2027-01-08 16:59:00', 'UTC'),
                CarbonImmutable::parse('2027-01-10 17:00:00', 'UTC')
            )
        );
    }

    public function test_count_working_days_clamps_future_timestamps_to_zero(): void
    {
        $service = app(WorkingDayService::class);
        $tz = 'Asia/Phnom_Penh';

        $this->assertSame(
            0,
            $service->countWorkingDays(
                CarbonImmutable::parse('2027-01-15 10:00:00', $tz),
                CarbonImmutable::parse('2027-01-11 10:00:00', $tz)
            )
        );

        $this->assertSame(
            0,
            $service->workingDaysSince(
                CarbonImmutable::parse('2027-01-11 10:00:01', $tz),
                CarbonImmutable::parse('2027-01-11 10:00:00', $tz)
            )
        );
    }

    public function test_aging_state_thresholds_apply_to_active_columns_and_keep_done_neutral(): void
    {
        $service = app(WorkingDayService::class);

        $activeStatuses = [
            WorkItemStatus::Todo,
            WorkItemStatus::InProgress,
            WorkItemStatus::Review,
        ];

        foreach ($activeStatuses as $status) {
            $this->assertSame('neutral', $service->agingState($status, 0));
            $this->assertSame('neutral', $service->agingState($status, 1));
            $this->assertSame('neutral', $service->agingState($status, 2));
            $this->assertSame('warning', $service->agingState($status, 3));
            $this->assertSame('warning', $service->agingState($status, 4));
            $this->assertSame('warning', $service->agingState($status, 5));
            $this->assertSame('critical', $service->agingState($status, 6));
            $this->assertSame('critical', $service->agingState($status, 15));
        }

        foreach ([0, 1, 2, 3, 5, 6, 30] as $days) {
            $this->assertSame('neutral', $service->agingState(WorkItemStatus::Done, $days));
        }
    }

    public function test_card_age_formats_singular_plural_labels_tooltips_and_falls_back_to_created_at(): void
    {
        $service = app(WorkingDayService::class);
        $project = Project::factory()->active()->create();

        Carbon::setTestNow('2027-01-11 10:00:00'); // Monday in Asia/Phnom_Penh
        try {
            $zeroDays = WorkItem::factory()->forProject($project)->todo()->create([
                'status_changed_at' => Carbon::parse('2027-01-11 08:30:00', 'Asia/Phnom_Penh'),
            ]);
            $oneDay = WorkItem::factory()->forProject($project)->inProgress()->create([
                'status_changed_at' => Carbon::parse('2027-01-08 17:00:00', 'Asia/Phnom_Penh'), // Friday
            ]);
            $threeDays = WorkItem::factory()->forProject($project)->review()->create([
                'status_changed_at' => Carbon::parse('2027-01-06 09:00:00', 'Asia/Phnom_Penh'), // Wednesday
            ]);
            $sixDays = WorkItem::factory()->forProject($project)->inProgress()->create([
                'status_changed_at' => Carbon::parse('2027-01-01 09:00:00', 'Asia/Phnom_Penh'), // Previous Friday
            ]);
            $doneOld = WorkItem::factory()->forProject($project)->done()->create([
                'status_changed_at' => Carbon::parse('2026-12-21 09:00:00', 'Asia/Phnom_Penh'),
            ]);

            $age0 = $service->cardAge($zeroDays);
            $this->assertSame(0, $age0['days']);
            $this->assertSame('0d', $age0['label']);
            $this->assertSame('0 working days', $age0['long_label']);
            $this->assertSame('neutral', $age0['state']);
            $this->assertStringContainsString('weekends excluded', $age0['tooltip']);
            $this->assertStringNotContainsString("\u{2014}", $age0['tooltip']);
            $this->assertStringNotContainsString("\u{2013}", $age0['tooltip']);

            $age1 = $service->cardAge($oneDay);
            $this->assertSame(1, $age1['days']);
            $this->assertSame('1d', $age1['label']);
            $this->assertSame('1 working day', $age1['long_label']);
            $this->assertSame('neutral', $age1['state']);
            $this->assertSame(
                'Status: In Progress for 1 working day (since 2027-01-08 17:00, weekends excluded)',
                $age1['tooltip']
            );
            $this->assertSame(
                'Status age: 1 working day (In Progress), since 2027-01-08 17:00, weekends excluded',
                $age1['aria_label']
            );

            $age3 = $service->cardAge($threeDays);
            $this->assertSame(3, $age3['days']);
            $this->assertSame('warning', $age3['state']);

            $age6 = $service->cardAge($sixDays);
            $this->assertSame(6, $age6['days']);
            $this->assertSame('critical', $age6['state']);

            $ageDone = $service->cardAge($doneOld);
            $this->assertGreaterThan(10, $ageDone['days']);
            $this->assertSame('neutral', $ageDone['state']);

            // Simulate legacy null status_changed_at in memory -> falls back to created_at.
            $fallbackItem = new WorkItem([
                'status' => WorkItemStatus::Todo,
            ]);
            $fallbackItem->status_changed_at = null;
            $fallbackItem->created_at = Carbon::parse('2027-01-07 09:00:00', 'Asia/Phnom_Penh'); // Thursday

            $fallbackAge = $service->cardAge($fallbackItem);
            $this->assertSame(2, $fallbackAge['days']);
            $this->assertSame('2 working days', $fallbackAge['long_label']);
            $this->assertSame('2027-01-07 09:00', $fallbackAge['since']);

            // Shared snapshot map indexes strictly by work item id.
            $map = $service->cardAgeMapForItems(collect([$zeroDays, $oneDay, $doneOld]));
            $this->assertSame([$zeroDays->id, $oneDay->id, $doneOld->id], array_keys($map));
            $this->assertSame('0d', $map[$zeroDays->id]['label']);
            $this->assertSame('1d', $map[$oneDay->id]['label']);
            $this->assertSame('neutral', $map[$doneOld->id]['state']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_blocked_state_treats_three_working_days_as_non_critical_and_more_than_three_as_critical(): void
    {
        $service = app(WorkingDayService::class);

        $this->assertSame(3, WorkingDayService::BLOCKED_ATTENTION_DAYS);

        foreach ([0, 1, 2, 3] as $days) {
            $this->assertSame('blocked', $service->blockedState($days), "Expected {$days} working days to remain non-critical.");
        }

        foreach ([4, 5, 6, 12] as $days) {
            $this->assertSame('critical', $service->blockedState($days), "Expected {$days} working days to be critical.");
        }
    }

    public function test_blocked_age_excludes_weekends_respects_timezone_and_omits_unblocked_items(): void
    {
        $service = app(WorkingDayService::class);
        $project = Project::factory()->active()->create();

        // Monday 2027-01-11 10:00 Asia/Phnom_Penh
        Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Asia/Phnom_Penh'));
        try {
            $unblocked = WorkItem::factory()->forProject($project)->inProgress()->create();

            // Blocked Friday 2027-01-08 23:00 +07 -> Monday 10:00 +07 = 1 working day
            $oneDay = WorkItem::factory()->forProject($project)->inProgress()->create([
                'is_blocked' => true,
                'blocked_reason' => 'Waiting for credentials.',
                'blocked_at' => Carbon::parse('2027-01-08 23:00:00', 'Asia/Phnom_Penh'),
            ]);

            // Blocked Wednesday 2027-01-06 09:00 +07 -> Monday 10:00 +07 = 3 working days (Thu, Fri, Mon) -> NOT critical
            $threeDays = WorkItem::factory()->forProject($project)->inProgress()->create([
                'is_blocked' => true,
                'blocked_reason' => 'Awaiting design approval.',
                'blocked_at' => Carbon::parse('2027-01-06 09:00:00', 'Asia/Phnom_Penh'),
            ]);

            // Blocked Tuesday 2027-01-05 09:00 +07 -> Monday 10:00 +07 = 4 working days (Wed, Thu, Fri, Mon) -> critical
            $fourDays = WorkItem::factory()->forProject($project)->inProgress()->create([
                'is_blocked' => true,
                'blocked_reason' => 'Vendor outage.',
                'blocked_at' => Carbon::parse('2027-01-05 09:00:00', 'Asia/Phnom_Penh'),
            ]);

            // Future blocked_at clamped to 0d
            $future = WorkItem::factory()->forProject($project)->inProgress()->create([
                'is_blocked' => true,
                'blocked_reason' => 'Clock skew check.',
                'blocked_at' => Carbon::parse('2027-01-12 09:00:00', 'Asia/Phnom_Penh'),
            ]);

            $this->assertNull($service->blockedAge($unblocked));

            $age1 = $service->blockedAge($oneDay);
            $this->assertNotNull($age1);
            $this->assertSame(1, $age1['days']);
            $this->assertSame('1d', $age1['label']);
            $this->assertSame('1 working day', $age1['long_label']);
            $this->assertSame('blocked', $age1['state']);
            $this->assertFalse($age1['exceeds_attention_threshold']);
            $this->assertSame('2027-01-08 23:00', $age1['since']);
            $this->assertStringNotContainsString("\u{2014}", $age1['tooltip']);
            $this->assertStringNotContainsString("\u{2013}", $age1['tooltip']);

            // Passing a UTC reference timestamp converts cleanly to Asia/Phnom_Penh (03:00 UTC = 10:00 +07).
            $utcRefAge = $service->blockedAge($oneDay, CarbonImmutable::parse('2027-01-11 03:00:00', 'UTC'));
            $this->assertNotNull($utcRefAge);
            $this->assertSame('2027-01-08 23:00', $utcRefAge['since']);
            $this->assertSame(1, $utcRefAge['days']);

            // Weekend rollover: Fri 23:00 +07 to Sun 23:55 +07 (16:55 UTC) = 0d; Mon 00:05 +07 (17:05 UTC) = 1d.
            $sundayAge = $service->blockedAge($oneDay, CarbonImmutable::parse('2027-01-10 16:55:00', 'UTC'));
            $mondayAge = $service->blockedAge($oneDay, CarbonImmutable::parse('2027-01-10 17:05:00', 'UTC'));
            $this->assertSame(0, $sundayAge['days']);
            $this->assertSame(1, $mondayAge['days']);

            $age3 = $service->blockedAge($threeDays);
            $this->assertNotNull($age3);
            $this->assertSame(3, $age3['days']);
            $this->assertSame('blocked', $age3['state']);
            $this->assertFalse($age3['exceeds_attention_threshold']);
            $this->assertStringNotContainsString('Over 3 working days', $age3['tooltip']);

            $age4 = $service->blockedAge($fourDays);
            $this->assertNotNull($age4);
            $this->assertSame(4, $age4['days']);
            $this->assertSame('critical', $age4['state']);
            $this->assertTrue($age4['exceeds_attention_threshold']);
            $this->assertStringContainsString('Over 3 working days', $age4['tooltip']);
            $this->assertStringContainsString('over 3 working days', $age4['aria_label']);

            $ageFuture = $service->blockedAge($future);
            $this->assertNotNull($ageFuture);
            $this->assertSame(0, $ageFuture['days']);
            $this->assertSame('blocked', $ageFuture['state']);

            $map = $service->blockedAgeMapForItems(collect([$unblocked, $oneDay, $threeDays, $fourDays]));
            $this->assertSame([$oneDay->id, $threeDays->id, $fourDays->id], array_keys($map));
            $this->assertArrayNotHasKey($unblocked->id, $map);
        } finally {
            Carbon::setTestNow();
        }
    }
}
