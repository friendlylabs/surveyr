<?php

namespace Database\Factories;

use App\Models\FlagGroup;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FlagGroup>
 */
class FlagGroupFactory extends Factory
{
    /**
     * Define the model's default state: a review group of three flags.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => 'Field review',
            'description' => null,
            'flags' => [
                ['key' => 'a1b2c3d4', 'label' => 'Verified', 'color' => '#19b394'],
                ['key' => 'b2c3d4e5', 'label' => 'Needs follow-up', 'color' => '#eda100'],
                ['key' => 'c3d4e5f6', 'label' => 'Rejected', 'color' => '#e34948'],
            ],
        ];
    }

    /**
     * In the given workspace, i.e. FlagGroup::factory()->in($workspace).
     */
    public function in(Workspace $workspace): static
    {
        return $this->state(fn (array $attributes) => ['workspace_id' => $workspace->id]);
    }

    /**
     * Started by the user, i.e. FlagGroup::factory()->by($user).
     */
    public function by(User $user): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => $user->id]);
    }
}
