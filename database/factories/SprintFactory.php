<?php

namespace Database\Factories;

use App\Enums\SprintStatus;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Sprint>
 */
class SprintFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = Carbon::today();

        return [
            'project_id' => Project::factory()->standard(),
            'name' => 'Sprint '.fake()->unique()->numberBetween(1, 999),
            'goal' => fake()->sentence(),
            'start_date' => $startDate->toDateString(),
            'end_date' => $startDate->copy()->addDays(13)->toDateString(),
            'capacity_points' => 20,
            'capacity_note' => null,
            'status' => SprintStatus::Planned,
            'created_by' => function (array $attributes): int {
                $project = isset($attributes['project_id'])
                    ? Project::query()->find((int) $attributes['project_id'])
                    : null;

                return $project?->manager_id ?? User::factory()->projectManager()->create()->id;
            },
            'started_at' => null,
            'completed_at' => null,
        ];
    }

    public function forProject(Project $project): static
    {
        return $this->state(fn (array $attributes): array => [
            'project_id' => $project->id,
        ]);
    }

    public function createdBy(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'created_by' => $user->id,
        ]);
    }

    public function planned(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SprintStatus::Planned,
            'started_at' => null,
            'completed_at' => null,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SprintStatus::Active,
            'started_at' => now(),
            'completed_at' => null,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => SprintStatus::Completed,
            'started_at' => $attributes['started_at'] ?? now()->subDays(14),
            'completed_at' => now(),
        ]);
    }

    public function withoutGoal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'goal' => null,
        ]);
    }

    public function withCapacity(int $points, ?string $note = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'capacity_points' => $points,
            'capacity_note' => $note,
        ]);
    }

    public function dateRange(string|DateTimeInterface $startDate, string|DateTimeInterface $endDate): static
    {
        return $this->state(fn (array $attributes): array => [
            'start_date' => Carbon::parse($startDate)->toDateString(),
            'end_date' => Carbon::parse($endDate)->toDateString(),
        ]);
    }
}
