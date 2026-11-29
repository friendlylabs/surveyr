<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * FormZone
 *
 * A form reading a zone's public link (ZoneReferences keeps these in step with the form on each save): the sheet it
 * asks for (null for the whole zone) and the column names it reads. The zone's page warns before renaming, hiding or
 * deleting one of them, since the form names them in its link.
 */
#[Fillable(['form_id', 'zone_id', 'sheet', 'columns'])]
#[Hidden(['id', 'form_id', 'zone_id'])]
class FormZone extends Model
{
    /** Column types and casting. */
    protected function casts(): array
    {
        return [
            'columns' => 'array',
        ];
    }

    /** The form. */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /** The zone it reads. */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }
}
