<?php

namespace Database\Factories;

use App\Enums\WorkItemStatus;
use App\Models\BoardColumn;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BoardColumn>
 */
class BoardColumnFactory extends Factory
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
            'name' => WorkItemStatus::Todo->label(),
            'status' => WorkItemStatus::Todo->value,
            'position' => 1,
            'wip_limit' => null,
        ];
    }

    public function forProject(Project $project): static
    {
        return $this->state(fn (array $attributes): array => [
            'project_id' => $project->id,
        ]);
    }

    public function status(WorkItemStatus $status, ?string $name = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => $status->value,
            'name' => $name ?? $status->label(),
        ]);
    }

    public function position(int $position): static
    {
        return $this->state(fn (array $attributes): array => [
            'position' => $position,
        ]);
    }

    public function wipLimit(?int $wipLimit): static
    {
        return $this->state(fn (array $attributes): array => [
            'wip_limit' => $wipLimit,
        ]);
    }
}
