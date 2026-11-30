<?php

namespace Database\Factories;

use App\Models\Integration;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Api\Abilities;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Integration>
 */
class IntegrationFactory extends Factory
{
    /**
     * Define the model's default state: a key that reads every form and its responses.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => 'Reporting warehouse',
            'description' => null,
            'abilities' => [Abilities::FORMS_READ, Abilities::RESPONSES_READ],
            'all_forms' => true,
        ];
    }

    /**
     * In the given workspace, i.e. Integration::factory()->in($workspace).
     */
    public function in(Workspace $workspace): static
    {
        return $this->state(fn (array $attributes) => ['workspace_id' => $workspace->id]);
    }

    /**
     * Made by the user, i.e. Integration::factory()->by($user).
     */
    public function by(User $user): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => $user->id]);
    }

    /**
     * With these abilities, i.e. Integration::factory()->can(Abilities::ZONES_READ).
     */
    public function can(string ...$abilities): static
    {
        return $this->state(fn (array $attributes) => ['abilities' => $abilities]);
    }
}
