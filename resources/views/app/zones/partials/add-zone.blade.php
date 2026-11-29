{{-- New zone (ZonesController@store), in a modal; the zone opens with an empty first sheet --}}
<x-dialog.modal id="addZone" :title="__('New zone')" :subtitle="__('Forms use its sheets for their choices.')" :action="route('zones.store')" :submit="__('Create zone')">
    <x-form.input id="addZoneName" name="name" maxlength="100" autocomplete="off" required :label="__('Name')" :placeholder="__('e.g. Schools')" data-pc-autofocus />
    <x-form.textarea id="addZoneDescription" name="description" maxlength="500" rows="3" :label="__('Description')" />
</x-dialog.modal>
