<?php

namespace App\Models;

use App\Models\Concerns\HasHash;
use Database\Factories\ZoneRowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ZoneRow
 *
 * One row of a zone sheet: its cells by column key ({key: value}; text and choices as strings, numbers as numbers,
 * dates as YYYY-MM-DD, empty cells left out) and its place among the sheet's rows. The hash is kept when one is given,
 * so the editor can name the rows it adds.
 */
#[Fillable(['hash', 'position', 'cells'])]
#[Hidden(['id', 'sheet_id', 'updated_by'])]
class ZoneRow extends Model
{
    /** @use HasFactory<ZoneRowFactory> */
    use HasFactory, HasHash;

    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'cells' => 'array',
            'position' => 'float',
        ];
    }

    /** Its sheet. */
    public function sheet(): BelongsTo
    {
        return $this->belongsTo(ZoneSheet::class, 'sheet_id');
    }
}
