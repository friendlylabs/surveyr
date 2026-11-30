<?php

namespace App\Http\Resources\Api\V2;

use App\Models\Zone;
use App\Models\ZoneSheet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * ZoneResource
 *
 * A zone on the API: its name, version (up by one on every change) and public link; with its sheets loaded, each
 * sheet's columns ({key, name, type, options?, public}) in order and how many rows it has. Rows name their cells by
 * column key, so the columns say what each key is.
 *
 * @mixin Zone
 */
class ZoneResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->hash,
            'name' => $this->name,
            'description' => $this->description,
            'version' => $this->version,
            'public_url' => $this->is_public ? $this->publicUrl() : null,
            'updated_at' => $this->updated_at?->toIso8601String(),
            'sheets' => $this->whenLoaded('sheets', fn () => $this->sheets->map(fn (ZoneSheet $sheet) => [
                'id' => $sheet->hash,
                'name' => $sheet->name,
                'columns' => array_map(fn (array $column) => array_intersect_key($column, array_flip(['key', 'name', 'type', 'options', 'public'])), array_values($sheet->columns ?? [])),
                'rows_count' => $sheet->rows_count,
                'links' => ['rows' => route('api.v2.zones.rows', [$this->resource, $sheet->hash])],
            ])->values()),
            'links' => [
                'self' => route('api.v2.zones.show', $this->resource),
                'changes' => route('api.v2.zones.changes', $this->resource),
            ],
        ];
    }
}
