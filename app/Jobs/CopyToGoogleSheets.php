<?php

namespace App\Jobs;

use App\Models\Connector;
use App\Models\Form;
use App\Models\Submission;
use App\Support\Connectors\GoogleSheets;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * CopyToGoogleSheets
 *
 * Adds responses to a Google Sheets connector's spreadsheet (GoogleSheets::append), in the order they came in. A
 * failed try is tried again after BACKOFF seconds, up to TRIES in all; the last failure is noted on the connector,
 * which Integrations › Connectors shows.
 */
class CopyToGoogleSheets implements ShouldQueue
{
    use Queueable;

    /** Attempts in all. */
    const TRIES = 5;

    /** Most responses one job adds (a backfill is split into jobs this size). */
    const BATCH = 500;

    /** The worker's limit on attempts. */
    public int $tries = self::TRIES;

    /** Seconds one attempt may run. */
    public int $timeout = 120;

    /** A connector or form deleted in the meantime is dropped. */
    public bool $deleteWhenMissingModels = true;

    /**
     * @param  list<int>  $responseIds
     */
    public function __construct(public Connector $connector, public Form $form, public array $responseIds) {}

    /** Seconds before each retry: a minute, 5 minutes, half an hour, 2 hours. */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    /** Execute the job. */
    public function handle(): void
    {
        if (! $this->connector->follows($this->form)) {
            return;
        }

        $responses = Submission::withoutGlobalScopes()->with('payload')->where('form_id', $this->form->id)->whereIn('id', $this->responseIds)
            ->orderBy('created_at')->orderBy('id')->get();
        GoogleSheets::append($this->connector, $this->form, $responses);
        $this->connector->ran();
    }

    /** Out of tries: the connector says why. */
    public function failed(?Throwable $exception): void
    {
        $this->connector->ran($exception?->getMessage() ?: __('Couldn\'t add responses to the spreadsheet.'));
    }
}
