<?php

namespace Database\Factories;

use App\Models\Form;
use App\Models\FormAsset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FormAsset>
 */
class FormAssetFactory extends Factory
{
    /**
     * Define the model's default state: a small PNG kept on this server (write its file with `stored()`).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_id' => Form::factory(),
            'workspace_id' => fn (array $attributes) => Form::withoutGlobalScope('workspace')->find($attributes['form_id'])->workspace_id,
            'disk' => 'local',
            'path' => fn (array $attributes) => 'forms/'.Str::random(40).'.png',
            'name' => fake()->word().'.png',
            'type' => 'image/png',
            'size' => 4,
        ];
    }

    /** An image of the given form. */
    public function of(Form $form): static
    {
        return $this->state(fn (array $attributes) => ['form_id' => $form->id, 'workspace_id' => $form->workspace_id]);
    }

    /** With its file written to its storage, holding the given bytes. */
    public function stored(string $bytes = 'PNG1'): static
    {
        return $this->state(['size' => strlen($bytes)])->afterCreating(fn (FormAsset $asset) => $asset->storage()->put($asset->path, $bytes));
    }
}
