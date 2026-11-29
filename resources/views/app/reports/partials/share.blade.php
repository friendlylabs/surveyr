{{--
    The public link (ReportShareController): off, on (the link to copy, and turning it off), or waiting for the report
    to be published. Readers of the link see what's published; the numbers in its text are those saved at publishing.
    $returnTo: the page it's on (show, edit), which its buttons come back to.
--}}
<x-dialog.modal id="shareReport" :title="__('Share report')" :subtitle="$report->title">
    @if (! $report->published_at)
        <p class="m-0 text-sm text-pc-text-2">{{ __('Publish the report first; the link shows what\'s published.') }}</p>
    @elseif ($report->share_key)
        @php($link = route('public.reports.show', $report->share_key))
        <div>
            <label class="pc-label" for="shareReportLink">{{ __('Public link') }}</label>
            <div class="flex items-start gap-2">
                <input id="shareReportLink" value="{{ $link }}" readonly class="pc-input pc-mono" onfocus="this.select()">
                <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-report-copy="{{ $link }}" aria-label="{{ __('Copy link') }}" data-pc-tooltip="{{ __('Copy link') }}">
                    <i class="fa-regular fa-copy" aria-hidden="true"></i>
                </button>
            </div>
            <div class="pc-field-hint">{{ __('Anyone with the link can read the report without signing in. Its charts follow new responses; the numbers in its text are those saved when it was last published.') }}</div>
        </div>
    @else
        <p class="m-0 text-sm text-pc-text-2">{{ __('Turn the public link on and anyone with it can read the report without signing in. Its responses themselves stay in the app.') }}</p>
    @endif

    <x-slot:footer>
        <button type="button" class="pc-btn pc-btn-secondary" data-pc-dismiss="modal">{{ __('Close') }}</button>
        @if ($report->published_at && $report->share_key)
            <form method="POST" action="{{ route('reports.share.destroy', $report) }}" onsubmit="submitForm(event)">
                <input type="hidden" name="return" value="{{ $returnTo ?? 'show' }}">
                <button type="submit" class="pc-btn pc-btn-danger" data-pc-confirm="{{ __('Turn the public link off?') }}" data-pc-confirm-text="{{ __('The link stops working; turning it on again makes a new one.') }}" data-pc-confirm-icon="warning" data-pc-confirm-button="{{ __('Turn off') }}">{{ __('Turn off link') }}</button>
            </form>
        @elseif ($report->published_at)
            <form method="POST" action="{{ route('reports.share', $report) }}" onsubmit="submitForm(event)">
                <input type="hidden" name="return" value="{{ $returnTo ?? 'show' }}">
                <button type="submit" class="pc-btn pc-btn-primary">{{ __('Turn on link') }}</button>
            </form>
        @endif
    </x-slot:footer>
</x-dialog.modal>
