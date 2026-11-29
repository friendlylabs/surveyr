<?php

namespace Database\Factories;

use App\Models\Form;
use App\Models\Report;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'title' => rtrim(fake()->sentence(3), '.'),
            'description' => null,
            'draft' => ['sections' => []],
        ];
    }

    /**
     * In the given workspace, i.e. Report::factory()->in($workspace).
     */
    public function in(Workspace $workspace): static
    {
        return $this->state(fn (array $attributes) => ['workspace_id' => $workspace->id]);
    }

    /**
     * Started by the user, i.e. Report::factory()->by($user).
     */
    public function by(User $user): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => $user->id]);
    }

    /**
     * Drawing on the given forms (in the first one's workspace), named form, form_2, ... for SurveyQL.
     */
    public function on(Form ...$forms): static
    {
        return $this->state(fn (array $attributes) => ['workspace_id' => $forms[0]->workspace_id])
            ->afterCreating(function (Report $report) use ($forms) {
                foreach ($forms as $index => $form) {
                    $report->forms()->attach($form->id, ['alias' => $index ? 'form_'.($index + 1) : 'form', 'position' => $index]);
                }
            });
    }

    /**
     * With the given sections in its draft, i.e. Report::factory()->sections([...]).
     *
     * @param  list<array<string, mixed>>  $sections
     */
    public function sections(array $sections): static
    {
        return $this->state(fn (array $attributes) => ['draft' => ['sections' => $sections]]);
    }

    /**
     * Published as its draft stands.
     */
    public function published(): static
    {
        return $this->state(fn (array $attributes) => ['content' => $attributes['draft'] ?? ['sections' => []], 'published_at' => now()]);
    }
}
