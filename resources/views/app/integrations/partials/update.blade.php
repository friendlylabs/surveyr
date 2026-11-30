{{-- One edit panel for the whole list (IntegrationsController@update); app.js fills it from the clicked row's data-pc-edit payload --}}
<x-dialog.offcanvas id="editIntegration" :title="__('Edit API key')" subtitle="" :action="route('integrations.update', ['integration' => '__ID__'])" :submit="__('Save changes')">
    @include('app.integrations.partials.fields', ['prefix' => 'editIntegration'])
</x-dialog.offcanvas>
