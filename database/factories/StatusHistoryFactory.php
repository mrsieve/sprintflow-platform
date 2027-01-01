<?php

namespace Database\Factories;

use App\Enums\WorkItemStatus;
use App\Models\StatusHistory;
use App\Models\User;
use App\Models\WorkItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StatusHistory>
 */
class StatusHistoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_item_id' => WorkItem::factory(),
            'from_status' => WorkItemStatus::Todo,
            'to_status' => WorkItemStatus::InProgress,
            'changed_by' => User::factory()->developer(),
            'changed_at' => now(),
        ];
    }

    public function forWorkItem(WorkItem $workItem): static
    {
        return $this->state(fn (array $attributes): array => [
            'work_item_id' => $workItem->id,
        ]);
    }

    public function changedBy(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'changed_by' => $user->id,
        ]);
    }

    public function transition(WorkItemStatus $from, WorkItemStatus $to): static
    {
        return $this->state(fn (array $attributes): array => [
            'from_status' => $from,
            'to_status' => $to,
        ]);
    }

    public function at(CarbonInterface $timestamp): static
    {
        return $this->state(fn (array $attributes): array => [
            'changed_at' => $timestamp,
        ]);
    }
}
