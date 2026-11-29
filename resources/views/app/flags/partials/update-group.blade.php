{{-- Edit a flag group (FlagGroupsController@update), a side panel shared by the list's rows: each fills it with its group (pages/flags.js) --}}
<x-dialog.offcanvas id="editFlagGroup" :title="__('Edit flag group')" subtitle="" action="#" :submit="__('Save')" data-flag-editor>
    @include('app.flags.partials.group-fields', ['prefix' => 'editFlagGroup', 'flagsHint' => __('Renaming or recolouring a flag keeps its responses flagged; taking a flag out unflags them.')])
</x-dialog.offcanvas>
