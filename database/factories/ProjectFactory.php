<?php

namespace Database\Factories;

use App\Enums\ProjectCriticality;
use App\Enums\ProjectProfile;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'PRJ'.fake()->unique()->numberBetween(100, 999999),
            'name' => fake()->words(3, true),
            'objective' => fake()->sentence(),
            'description' => fake()->optional()->paragraph(),
            'manager_id' => User::factory()->projectManager(),
            'product_owner_id' => null,
            'created_by' => fn (array $attributes) => $attributes['manager_id'],
            'team_size' => 4,
            'duration_weeks' => 8,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addWeeks(8)->toDateString(),
            'has_external_customer' => false,
            'requires_contract' => false,
            'criticality' => ProjectCriticality::Medium,
            'suggested_profile' => ProjectProfile::Standard,
            'profile' => ProjectProfile::Standard,
            'profile_override_reason' => null,
            'status' => ProjectStatus::Draft,
            'activated_at' => null,
            'next_item_number' => 1,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProjectStatus::Draft,
            'activated_at' => null,
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProjectStatus::Active,
            'activated_at' => now(),
        ]);
    }

    public function formal(): static
    {
        return $this->state(fn (array $attributes) => [
            'team_size' => 5,
            'duration_weeks' => 12,
            'has_external_customer' => true,
            'requires_contract' => true,
            'criticality' => ProjectCriticality::High,
            'suggested_profile' => ProjectProfile::Formal,
            'profile' => ProjectProfile::Formal,
        ]);
    }

    public function standard(): static
    {
        return $this->state(fn (array $attributes) => [
            'team_size' => 4,
            'duration_weeks' => 8,
            'has_external_customer' => false,
            'requires_contract' => false,
            'criticality' => ProjectCriticality::Medium,
            'suggested_profile' => ProjectProfile::Standard,
            'profile' => ProjectProfile::Standard,
        ]);
    }

    public function lite(): static
    {
        return $this->state(fn (array $attributes) => [
            'team_size' => 3,
            'duration_weeks' => 4,
            'has_external_customer' => false,
            'requires_contract' => false,
            'criticality' => ProjectCriticality::Low,
            'suggested_profile' => ProjectProfile::Lite,
            'profile' => ProjectProfile::Lite,
        ]);
    }

    public function withProductOwner(?User $productOwner = null): static
    {
        return $this->state(fn (array $attributes) => [
            'product_owner_id' => $productOwner?->id ?? User::factory()->productOwner(),
        ]);
    }
}
