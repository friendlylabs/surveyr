<?php

namespace Database\Factories;

use App\Models\ZoneRow;
use App\Models\ZoneSheet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ZoneRow>
 */
class ZoneRowFactory extends Factory
{
    /**
     * Define the model's default state: an empty row at the top.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sheet_id' => ZoneSheet::factory(),
            'position' => 1,
            'cells' => [],
        ];
    }
}
