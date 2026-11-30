{{-- Edit panels shared by the list's rows, one per type (ConnectorsController@update); app.js fills each from the clicked row's data-pc-edit payload --}}
<x-dialog.offcanvas id="editDigest" :title="__('Edit email digest')" subtitle="" :action="route('connectors.update', ['connector' => '__ID__'])" :submit="__('Save changes')">
    @include('app.integrations.partials.connector-fields', ['prefix' => 'editDigest', 'type' => App\Models\Connector::DIGEST])
</x-dialog.offcanvas>

<x-dialog.offcanvas id="editSheets" :title="__('Edit Google Sheets copy')" subtitle="" :action="route('connectors.update', ['connector' => '__ID__'])" :submit="__('Save changes')">
    @include('app.integrations.partials.connector-fields', ['prefix' => 'editSheets', 'type' => App\Models\Connector::SHEETS])
    <p class="m-0 text-xs text-pc-muted">{{ __('Forms added later get their own tab with their next response.') }}</p>
</x-dialog.offcanvas>
