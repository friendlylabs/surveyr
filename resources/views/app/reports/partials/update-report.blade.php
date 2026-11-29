{{-- A report's title and description (ReportsController@update), from the reports list: a row's Details fills it (app.js [data-pc-edit]) --}}
<x-dialog.modal id="editReport" :title="__('Report details')" subtitle="" action="#" :submit="__('Save')">
    <x-form.input id="editReportName" name="title" maxlength="160" autocomplete="off" required :label="__('Title')" />
    <x-form.textarea id="editReportDescription" name="description" rows="2" maxlength="300" :label="__('Description')" />
</x-dialog.modal>
