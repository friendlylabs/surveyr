<?php

namespace Database\Factories;

use App\Models\Zone;
use App\Models\ZoneRow;
use App\Models\ZoneSheet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ZoneSheet>
 */
class ZoneSheetFactory extends Factory
{
    /**
     * Define the model's default state: a sheet of two text columns, code and name.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'zone_id' => Zone::factory(),
            'name' => ZoneSheet::DEFAULT_NAME,
            'position' => 0,
            'columns' => [ZoneSheet::newColumn('code'), ZoneSheet::newColumn('name')],
            'frozen_columns' => 0,
        ];
    }

    /**
     * With these columns, by name (all text unless a type is given as name => type).
     *
     * @param  array<int|string, string>  $columns
     */
    public function columns(array $columns): static
    {
        return $this->state(fn (array $attributes) => ['columns' => collect($columns)->map(
            fn (string $value, int|string $key) => is_int($key) ? ZoneSheet::newColumn($value) : ZoneSheet::newColumn($key, $value)
        )->values()->all()]);
    }

    /**
     * With these rows, each given by column name, i.e. ->withRows([['code' => 'KE', 'name' => 'Kenya']]).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function withRows(array $rows): static
    {
        return $this->afterCreating(function (ZoneSheet $sheet) use ($rows) {
            $keys = array_column($sheet->columns, 'key', 'name');
            foreach (array_values($rows) as $index => $row) {
                $cells = [];
                foreach ($row as $name => $value) {
                    $cells[$keys[$name]] = $value;
                }
                ZoneRow::factory()->for($sheet, 'sheet')->create(['position' => $index + 1, 'cells' => $cells]);
            }
        });
    }
}
