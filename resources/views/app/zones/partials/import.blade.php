{{--
    Import a CSV or Excel file, in a modal; resources/js/zones/index.js reads the file in the browser and puts its sheets in
    through the sheet library (only the changes go to the server). A file dropped on the sheet opens it with the file
    chosen. Row 1 of each sheet in the file names its columns.
--}}
<x-dialog.modal id="importSheet" :title="__('Import a file')" :subtitle="__('CSV or Excel (.xlsx); row 1 names the columns.')">
    <div>
        <label class="pc-label required" for="importSheetFile">{{ __('File') }}</label>
        <input id="importSheetFile" type="file" accept=".csv,.txt,.xlsx" class="pc-input pc-spreadsheet-file" aria-describedby="importSheetFileError" data-import-file>
        <div class="pc-field-hint">{{ __('You can also drop a file anywhere on the sheet.') }}</div>
        <div id="importSheetFileError" class="pc-field-error" data-import-error hidden></div>
    </div>
    <fieldset class="flex flex-col gap-2.5">
        <legend class="pc-label mb-1.5">{{ __('How') }}</legend>
        <label class="pc-check items-start">
            <input type="radio" name="importMode" value="replace">
            <span>
                <span class="block font-semibold">{{ __('Replace the whole zone') }}</span>
                <span class="block text-xs text-pc-muted">{{ __('Every sheet here is deleted; the file\'s sheets take their place.') }}</span>
            </span>
        </label>
        <label class="pc-check items-start">
            <input type="radio" name="importMode" value="sheet">
            <span>
                <span class="block font-semibold">{{ __('Overwrite the open sheet') }}</span>
                <span class="block text-xs text-pc-muted">{{ __('Its columns and rows give way to the file\'s first sheet; it keeps its name.') }}</span>
            </span>
        </label>
        <label class="pc-check items-start">
            <input type="radio" name="importMode" value="append" checked>
            <span>
                <span class="block font-semibold">{{ __('Add as new sheets') }}</span>
                <span class="block text-xs text-pc-muted">{{ __('Each sheet in the file becomes a new sheet after the others.') }}</span>
            </span>
        </label>
    </fieldset>

    <x-slot:footer>
        <button type="button" class="pc-btn pc-btn-secondary" data-pc-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="button" class="pc-btn pc-btn-primary" data-import-submit>{{ __('Import') }}</button>
    </x-slot:footer>
</x-dialog.modal>
