<?php

namespace Database\Factories;

use App\Models\Connector;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Connector>
 */
class ConnectorFactory extends Factory
{
    /**
     * Define the model's default state: a daily digest at 8, following every form, to nobody yet.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'type' => Connector::DIGEST,
            'name' => 'Daily responses',
            'all_forms' => true,
            'settings' => ['frequency' => 'daily', 'weekday' => 1, 'hour' => 8, 'recipients' => []],
        ];
    }

    /**
     * In the given workspace, i.e. Connector::factory()->in($workspace).
     */
    public function in(Workspace $workspace): static
    {
        return $this->state(fn (array $attributes) => ['workspace_id' => $workspace->id]);
    }

    /**
     * A digest sent to these people, i.e. Connector::factory()->to($user).
     */
    public function to(User ...$users): static
    {
        return $this->state(fn (array $attributes) => ['settings' => [...$attributes['settings'], 'recipients' => array_map(fn (User $user) => $user->id, $users)]]);
    }

    /**
     * A Google Sheets connector, connected to a spreadsheet.
     */
    public function sheets(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => Connector::SHEETS,
            'name' => 'Responses sheet',
            'settings' => ['spreadsheet_id' => 'sheet-123', 'spreadsheet_url' => 'https://docs.google.com/spreadsheets/d/sheet-123', 'account' => 'team@example.org'],
            'secrets' => ['refresh_token' => 'refresh-123'],
        ]);
    }
}
