{{-- New flag group (FlagGroupsController@store), in a side panel that opens empty each time (pages/flags.js) --}}
<x-dialog.offcanvas id="addFlagGroup" :title="__('New flag group')" :subtitle="__('Forms pick it in their settings.')" :action="route('flags.store')" :submit="__('Create group')" data-flag-editor data-flag-new>
    @include('app.flags.partials.group-fields', ['prefix' => 'addFlagGroup'])
</x-dialog.offcanvas>
