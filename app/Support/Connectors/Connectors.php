<?php

namespace App\Support\Connectors;

use App\Jobs\CopyToGoogleSheets;
use App\Models\Connector;
use App\Models\Form;
use App\Models\Submission;

/**
 * Connectors
 *
 * Tells the connectors about a response as it's stored (ResponseIntake): each connected Google Sheets connector
 * following its form queues it to be added to the spreadsheet. Digests need nothing here; they count on their own
 * schedule (Digests).
 *   Connectors::responseStored($form, $submission)
 *   Connectors::backfill($connector)   queues every response in use to its forms' tabs (after connecting)
 */
class Connectors
{
    /** Queues the response to every connected spreadsheet following its form, once the response is saved. */
    public static function responseStored(Form $form, Submission $submission): void
    {
        Connector::withoutGlobalScopes()->ofType(Connector::SHEETS)->where('workspace_id', $form->workspace_id)->whereNotNull('secrets')
            ->get()
            ->filter(fn (Connector $connector) => $connector->setting('spreadsheet_id') && $connector->follows($form))
            ->each(fn (Connector $connector) => CopyToGoogleSheets::dispatch($connector, $form, [$submission->id])->afterCommit());
    }

    /** Queues the responses already in, oldest first, for each form the connector follows. */
    public static function backfill(Connector $connector): void
    {
        $connector->followedForms()->whereNull('forms.archived_at')->each(function (Form $form) use ($connector) {
            Submission::withoutGlobalScopes()->where('form_id', $form->id)->active()->orderBy('created_at')->orderBy('id')
                ->select('id')->chunk(CopyToGoogleSheets::BATCH, function ($responses) use ($connector, $form) {
                    CopyToGoogleSheets::dispatch($connector, $form, $responses->modelKeys());
                });
        });
    }
}
