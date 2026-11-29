<?php

namespace App\Console\Commands;

use App\Models\Form;
use App\Support\Zones\ZoneReferences;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * IndexZoneReferences
 *
 * Records, for every form, the zones it reads through their public link (ZoneReferences). Forms do this themselves
 * on each save; this catches up forms saved before the index existed or written around the model (an import).
 * Safe to run again: each form's records are replaced.
 */
#[Signature('zones:index-forms')]
#[Description('Record which zones each form reads, for the warnings on a zone\'s page')]
class IndexZoneReferences extends Command
{
    /** Walks every form, in id order. */
    public function handle(): int
    {
        $count = 0;
        Form::withoutGlobalScopes()->select(['id', 'content'])->lazyById(200)->each(function (Form $form) use (&$count) {
            ZoneReferences::index($form);
            $count++;
        });

        $this->components->info(trans_choice(':count form indexed.|:count forms indexed.', $count));

        return self::SUCCESS;
    }
}
