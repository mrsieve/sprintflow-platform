<?php

namespace App\Services;

use App\Enums\WorkItemStatus;
use App\Models\WorkItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class WorkingDayService
{
    public const DEFAULT_TIMEZONE = 'Asia/Phnom_Penh';

    public const AGING_WARNING_DAYS = 3;

    public const AGING_CRITICAL_DAYS = 6;

    /**
     * Attention Feed warning threshold for blocked work items.
     * Items blocked strictly MORE than this number of working days (4+) are critical.
     */
    public const BLOCKED_ATTENTION_DAYS = 3;

    /**
     * Resolve the configured application timezone.
     */
    public function timezone(): string
    {
        $configured = config('app.timezone');

        return is_string($configured) && $configured !== ''
            ? $configured
            : self::DEFAULT_TIMEZONE;
    }

    /**
     * Count whole working-day transitions (Monday through Friday) in the half-open
     * calendar date interval (from, to] evaluated in the application timezone.
     *
     * Examples:
     * - Same local calendar day: 0
     * - Friday to Saturday / Sunday: 0
     * - Friday to Monday: 1
     * - Saturday to Monday: 1
     * - Future start timestamp (from > to): 0
     */
    public function countWorkingDays(CarbonInterface $from, ?CarbonInterface $to = null): int
    {
        $timezone = $this->timezone();
        $end = $to !== null
            ? CarbonImmutable::instance($to)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);
        $start = CarbonImmutable::instance($from)->setTimezone($timezone);

        // Normalize to UTC midnight calendar dates so DST transitions never affect day counts.
        $startDate = CarbonImmutable::createFromDate($start->year, $start->month, $start->day, 'UTC')->startOfDay();
        $endDate = CarbonImmutable::createFromDate($end->year, $end->month, $end->day, 'UTC')->startOfDay();

        if ($endDate->lessThanOrEqualTo($startDate)) {
            return 0;
        }

        $totalDays = (int) $startDate->diffInDays($endDate);
        $fullWeeks = intdiv($totalDays, 7);
        $workingDays = $fullWeeks * 5;
        $remainingDays = $totalDays % 7;
        $startIsoWeekday = $startDate->dayOfWeekIso; // 1 (Mon) to 7 (Sun)

        for ($offset = 1; $offset <= $remainingDays; $offset++) {
            $weekday = (($startIsoWeekday - 1 + $offset) % 7) + 1;
            if ($weekday <= 5) {
                $workingDays++;
            }
        }

        return $workingDays;
    }

    /**
     * Convenience alias to count working days elapsed since the given timestamp.
     */
    public function workingDaysSince(CarbonInterface $from, ?CarbonInterface $now = null): int
    {
        return $this->countWorkingDays($from, $now);
    }

    /**
     * Determine the aging visual state for a work item's current status age.
     *
     * Done items remain neutral regardless of elapsed days.
     *
     * @return 'neutral'|'warning'|'critical'
     */
    public function agingState(WorkItemStatus $status, int $workingDays): string
    {
        if ($status === WorkItemStatus::Done) {
            return 'neutral';
        }

        if ($workingDays >= self::AGING_CRITICAL_DAYS) {
            return 'critical';
        }

        if ($workingDays >= self::AGING_WARNING_DAYS) {
            return 'warning';
        }

        return 'neutral';
    }

    /**
     * Calculate working-day card age metadata for a single work item.
     *
     * @return array{
     *     days: int,
     *     label: string,
     *     long_label: string,
     *     state: 'neutral'|'warning'|'critical',
     *     since: string,
     *     status: string,
     *     status_label: string,
     *     tooltip: string,
     *     aria_label: string
     * }
     */
    public function cardAge(WorkItem $workItem, ?CarbonInterface $now = null): array
    {
        $timezone = $this->timezone();
        $referenceNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        $rawTimestamp = $workItem->status_changed_at ?? $workItem->created_at ?? $referenceNow;
        $since = CarbonImmutable::instance($rawTimestamp)->setTimezone($timezone);

        $days = $this->countWorkingDays($since, $referenceNow);
        $status = $workItem->status;
        $statusLabel = $status->label();
        $state = $this->agingState($status, $days);
        $unit = $days === 1 ? 'working day' : 'working days';
        $longLabel = "{$days} {$unit}";
        $sinceFormatted = $since->format('Y-m-d H:i');

        $tooltip = "Status: {$statusLabel} for {$longLabel} (since {$sinceFormatted}, weekends excluded)";
        $ariaLabel = "Status age: {$longLabel} ({$statusLabel}), since {$sinceFormatted}, weekends excluded";

        return [
            'days' => $days,
            'label' => "{$days}d",
            'long_label' => $longLabel,
            'state' => $state,
            'since' => $sinceFormatted,
            'status' => $status->value,
            'status_label' => $statusLabel,
            'tooltip' => $tooltip,
            'aria_label' => $ariaLabel,
        ];
    }

    /**
     * Calculate card age metadata for a collection of work items using one shared timestamp snapshot.
     *
     * @param  Collection<int, WorkItem>  $items
     * @return array<int, array{
     *     days: int,
     *     label: string,
     *     long_label: string,
     *     state: 'neutral'|'warning'|'critical',
     *     since: string,
     *     status: string,
     *     status_label: string,
     *     tooltip: string,
     *     aria_label: string
     * }>
     */
    public function cardAgeMapForItems(Collection $items, ?CarbonInterface $now = null): array
    {
        $timezone = $this->timezone();
        $referenceNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        $ages = [];
        foreach ($items as $item) {
            $ages[$item->id] = $this->cardAge($item, $referenceNow);
        }

        return $ages;
    }

    /**
     * Determine the visual state for a blocked work item's working-day duration.
     *
     * Exactly 3 working days remains standard 'blocked'; strictly more than 3
     * working days (4+) becomes 'critical' for Attention Feed compatibility.
     *
     * @return 'blocked'|'critical'
     */
    public function blockedState(int $workingDays): string
    {
        if ($workingDays > self::BLOCKED_ATTENTION_DAYS) {
            return 'critical';
        }

        return 'blocked';
    }

    /**
     * Calculate working-day blocked duration metadata for a single work item.
     * Returns null when the work item is not currently blocked.
     *
     * @return array{
     *     days: int,
     *     label: string,
     *     long_label: string,
     *     state: 'blocked'|'critical',
     *     exceeds_attention_threshold: bool,
     *     since: string,
     *     tooltip: string,
     *     aria_label: string
     * }|null
     */
    public function blockedAge(WorkItem $workItem, ?CarbonInterface $now = null): ?array
    {
        if (! $workItem->is_blocked) {
            return null;
        }

        $timezone = $this->timezone();
        $referenceNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        $rawTimestamp = $workItem->blocked_at ?? $workItem->updated_at ?? $referenceNow;
        $since = CarbonImmutable::instance($rawTimestamp)->setTimezone($timezone);

        $days = $this->countWorkingDays($since, $referenceNow);
        $state = $this->blockedState($days);
        $exceedsThreshold = $days > self::BLOCKED_ATTENTION_DAYS;
        $unit = $days === 1 ? 'working day' : 'working days';
        $longLabel = "{$days} {$unit}";
        $sinceFormatted = $since->format('Y-m-d H:i');

        $tooltip = "Blocked for {$longLabel} (since {$sinceFormatted}, weekends excluded)";
        $ariaLabel = "Blocked duration: {$longLabel}, since {$sinceFormatted}, weekends excluded";

        if ($exceedsThreshold) {
            $tooltip .= '. Over 3 working days';
            $ariaLabel .= ', over 3 working days';
        }

        return [
            'days' => $days,
            'label' => "{$days}d",
            'long_label' => $longLabel,
            'state' => $state,
            'exceeds_attention_threshold' => $exceedsThreshold,
            'since' => $sinceFormatted,
            'tooltip' => $tooltip,
            'aria_label' => $ariaLabel,
        ];
    }

    /**
     * Calculate blocked duration metadata for a collection of work items using one shared timestamp snapshot.
     * Unblocked items are omitted from the returned map.
     *
     * @param  Collection<int, WorkItem>  $items
     * @return array<int, array{
     *     days: int,
     *     label: string,
     *     long_label: string,
     *     state: 'blocked'|'critical',
     *     exceeds_attention_threshold: bool,
     *     since: string,
     *     tooltip: string,
     *     aria_label: string
     * }>
     */
    public function blockedAgeMapForItems(Collection $items, ?CarbonInterface $now = null): array
    {
        $timezone = $this->timezone();
        $referenceNow = $now !== null
            ? CarbonImmutable::instance($now)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        $ages = [];
        foreach ($items as $item) {
            $age = $this->blockedAge($item, $referenceNow);
            if ($age !== null) {
                $ages[$item->id] = $age;
            }
        }

        return $ages;
    }
}
