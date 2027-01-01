<?php

namespace Database\Factories;

use App\Enums\WorkItemPriority;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkItem;
use App\Services\WorkItemKeyService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkItem>
 */
class WorkItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'sprint_id' => null,
            'parent_id' => null,
            'item_number' => function (array $attributes): int {
                $project = Project::query()->findOrFail((int) $attributes['project_id']);

                return app(WorkItemKeyService::class)->generateNextKey($project)['item_number'];
            },
            'item_key' => function (array $attributes): string {
                $project = Project::query()->findOrFail((int) $attributes['project_id']);

                return app(WorkItemKeyService::class)->formatKey($project->key, (int) $attributes['item_number']);
            },
            'title' => fake()->sentence(4),
            'description' => fake()->optional()->paragraph(),
            'acceptance_criteria' => null,
            'story_points' => 0,
            'estimated_minutes' => null,
            'type' => WorkItemType::Task,
            'priority' => WorkItemPriority::Medium,
            'status' => WorkItemStatus::Todo,
            'assignee_id' => null,
            'reporter_id' => User::factory()->developer(),
            'due_date' => null,
            'backlog_position' => null,
            'board_position' => 0,
            'is_blocked' => false,
            'blocked_reason' => null,
            'blocked_owner_id' => null,
            'blocked_at' => null,
            'started_at' => null,
            'done_at' => null,
            'status_changed_at' => now(),
            'reopened_count' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (WorkItem $workItem): void {
            $project = Project::query()->find($workItem->project_id);

            if ($project === null) {
                return;
            }

            $nextNumber = max((int) $project->next_item_number, $workItem->item_number + 1);

            if ($nextNumber !== (int) $project->next_item_number) {
                $project->next_item_number = $nextNumber;
                $project->save();
            }
        });
    }

    public function forProject(Project $project): static
    {
        return $this->state(fn (array $attributes): array => [
            'project_id' => $project->id,
        ]);
    }

    public function epic(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => WorkItemType::Epic,
            'parent_id' => null,
        ]);
    }

    public function story(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => WorkItemType::Story,
        ]);
    }

    public function task(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => WorkItemType::Task,
        ]);
    }

    public function bug(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => WorkItemType::Bug,
        ]);
    }

    public function priority(WorkItemPriority $priority): static
    {
        return $this->state(fn (array $attributes): array => [
            'priority' => $priority,
        ]);
    }

    public function lowPriority(): static
    {
        return $this->priority(WorkItemPriority::Low);
    }

    public function highPriority(): static
    {
        return $this->priority(WorkItemPriority::High);
    }

    public function urgent(): static
    {
        return $this->priority(WorkItemPriority::Urgent);
    }

    public function status(WorkItemStatus $status): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => $status,
        ]);
    }

    public function todo(): static
    {
        return $this->status(WorkItemStatus::Todo);
    }

    public function inProgress(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => WorkItemStatus::InProgress,
            'started_at' => now(),
        ]);
    }

    public function review(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => WorkItemStatus::Review,
            'started_at' => $attributes['started_at'] ?? now()->subDay(),
        ]);
    }

    public function done(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => WorkItemStatus::Done,
            'started_at' => $attributes['started_at'] ?? now()->subDays(2),
            'done_at' => now(),
        ]);
    }

    public function withStoryPoints(int $points): static
    {
        return $this->state(fn (array $attributes): array => [
            'story_points' => $points,
        ]);
    }

    public function withEstimate(int $minutes): static
    {
        return $this->state(fn (array $attributes): array => [
            'estimated_minutes' => $minutes,
        ]);
    }

    public function withAcceptanceCriteria(?string $criteria = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'acceptance_criteria' => $criteria ?? 'Verify the expected behavior and edge cases.',
        ]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'assignee_id' => $user->id,
        ]);
    }

    public function unassigned(): static
    {
        return $this->state(fn (array $attributes): array => [
            'assignee_id' => null,
        ]);
    }

    public function withParent(WorkItem $epic): static
    {
        return $this->state(fn (array $attributes): array => [
            'project_id' => $epic->project_id,
            'parent_id' => $epic->id,
        ]);
    }

    public function blocked(string $reason = 'Waiting for dependency.', ?User $owner = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_blocked' => true,
            'blocked_reason' => $reason,
            'blocked_owner_id' => $owner?->id ?? User::factory()->projectManager(),
            'blocked_at' => now(),
        ]);
    }
}
