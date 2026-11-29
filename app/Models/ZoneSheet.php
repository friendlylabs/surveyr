<?php

namespace App\Models;

use App\Models\Concerns\HasHash;
use Database\Factories\ZoneSheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ZoneSheet
 *
 * One tab of a zone: typed columns ({key, name, type, options?, width?, public}, in order) and rows (ZoneRow). The
 * name is the sheet's key in the public link (?sheet=) and the column names are the keys of each row there, so both
 * are unique and kept exactly as typed.
 */
#[Fillable(['name', 'position', 'columns', 'frozen_columns'])]
#[Hidden(['id', 'zone_id'])]
class ZoneSheet extends Model
{
    /** @use HasFactory<ZoneSheetFactory> */
    use HasFactory, HasHash;

    /** The column types. */
    const TYPES = ['text', 'number', 'choice', 'date'];

    /** The name a new zone's first sheet gets. */
    const DEFAULT_NAME = 'Sheet1';

    /** Defaults, as the columns have them, so a new sheet has them before it's read back. */
    protected $attributes = [
        'position' => 0,
        'frozen_columns' => 0,
        'version' => 1,
    ];

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'columns' => 'array',
            'position' => 'integer',
            'frozen_columns' => 'integer',
            'version' => 'integer',
        ];
    }

    /** Its zone. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Its rows, in order. */
    public function rows(): HasMany
    {
        return $this->hasMany(ZoneRow::class, 'sheet_id')->orderBy('position')->orderBy('id');
    }

    /**
     * The columns the public link shows, in order.
     *
     * @return list<array{key: string, name: string, type: string, public?: bool}>
     */
    public function publicColumns(): array
    {
        return array_values(array_filter($this->columns ?? [], fn (array $column) => $column['public'] ?? true));
    }

    /**
     * A column as a new sheet stores it: a fresh key (with a letter in it, as the sheet library makes them, so it never
     * reads as a number), text unless told otherwise, shown on the public link.
     *
     * @return array{key: string, name: string, type: string, public: bool}
     */
    public static function newColumn(string $name, string $type = 'text'): array
    {
        do {
            $key = bin2hex(random_bytes(4));
        } while (ctype_digit($key));

        return ['key' => $key, 'name' => $name, 'type' => $type, 'public' => true];
    }
}
