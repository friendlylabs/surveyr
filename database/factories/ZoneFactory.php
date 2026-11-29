<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Workspace;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Zone>
 */
class ZoneFactory extends Factory
{
    /**
     * Define the model's default state: a public zone with no sheets yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => 'Countries',
            'description' => null,
            'is_public' => true,
        ];
    }

    /**
     * In the given workspace, i.e. Zone::factory()->in($workspace).
     */
    public function in(Workspace $workspace): static
    {
        return $this->state(fn (array $attributes) => ['workspace_id' => $workspace->id]);
    }

    /**
     * Owned by the user, i.e. Zone::factory()->by($user).
     */
    public function by(User $user): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => $user->id]);
    }

    /**
     * Imported from legacy, addressed by md5 of its old id, i.e. Zone::factory()->legacy(2).
     */
    public function legacy(int $legacyId): static
    {
        return $this->state(fn (array $attributes) => ['legacy_key' => md5((string) $legacyId)]);
    }

    /**
     * Not served by the public link.
     */
    public function private(): static
    {
        return $this->state(fn (array $attributes) => ['is_public' => false]);
    }
}
