{{--
    A column's settings (from its menu in the sheet), in a side panel: its name (row 1), type, a choice column's options
    and whether the public link shows it. resources/js/zones/index.js fills it and applies it to the sheet, which saves it
    like any edit; a type the column's values don't all fit asks first.
--}}
<x-dialog.offcanvas id="zoneColumn" :title="__('Column settings')" :subtitle="__('Column')">
    <x-form.input id="zoneColumnName" name="name" maxlength="100" autocomplete="off" :label="__('Name')" :hint="__('Shown in row 1. Forms read the column by this name, so renaming it changes the public link.')" data-column-name />
    <x-form.select id="zoneColumnType" name="type" :label="__('Type')" :options="['text' => __('Text'), 'number' => __('Number'), 'choice' => __('Choice'), 'date' => __('Date')]" :search="false" data-column-type />
    <div data-column-options-field hidden>
        <x-form.textarea id="zoneColumnOptions" name="options" rows="6" :label="__('Options')" :hint="__('One per line. Cells only take one of these.')" data-column-options />
    </div>
    <div>
        <label class="pc-check"><input type="checkbox" name="public" value="1" data-column-public> {{ __('Show on the public link') }}</label>
        <div class="pc-field-hint">{{ __('Hidden columns stay in the sheet but forms and the mobile app don\'t get them.') }}</div>
    </div>
    <div id="zoneColumnError" class="pc-field-error" data-column-error hidden></div>

    <x-slot:footer>
        <button type="button" class="pc-btn pc-btn-secondary" data-pc-dismiss="offcanvas">{{ __('Close') }}</button>
        <button type="button" class="pc-btn pc-btn-primary" data-column-apply>{{ __('Apply') }}</button>
    </x-slot:footer>
</x-dialog.offcanvas>
