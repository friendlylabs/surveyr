{{-- New connector panels, one per type (ConnectorsController@store); a Google Sheets one goes on to Google to connect an account --}}
<x-dialog.offcanvas id="addDigest" :title="__('New email digest')" :subtitle="__('New responses, emailed each day or week.')" :action="route('connectors.store')" :submit="__('Set up digest')" data-pc-reset>
    <input type="hidden" name="type" value="{{ App\Models\Connector::DIGEST }}">
    @include('app.integrations.partials.connector-fields', ['prefix' => 'addDigest', 'type' => App\Models\Connector::DIGEST])
</x-dialog.offcanvas>

@if ($googleReady)
    <x-dialog.offcanvas id="addSheets" :title="__('New Google Sheets copy')" :subtitle="__('Each response added as a row, a tab per form.')" :action="route('connectors.store')" :submit="__('Continue to Google')" data-pc-reset>
        <input type="hidden" name="type" value="{{ App\Models\Connector::SHEETS }}">
        @include('app.integrations.partials.connector-fields', ['prefix' => 'addSheets', 'type' => App\Models\Connector::SHEETS])
        <p class="m-0 text-xs text-pc-muted">{{ __('Next, sign in to the Google account the spreadsheet goes in. The app reaches only the spreadsheets it makes there.') }}</p>
    </x-dialog.offcanvas>
@endif
