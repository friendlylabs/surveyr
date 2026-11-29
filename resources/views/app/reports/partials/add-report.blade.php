{{-- New report (ReportsController@store): a title, a line about it and the forms it draws on; its editor opens next --}}
<x-dialog.modal id="addReport" :title="__('New report')" :subtitle="__('More forms can be added from the editor.')" :action="route('reports.store')" :submit="__('Start report')" data-pc-reset>
    <x-form.input id="addReportName" name="title" maxlength="160" autocomplete="off" required :label="__('Title')" :placeholder="__('e.g. Water access, first round')" />
    <x-form.textarea id="addReportDescription" name="description" rows="2" maxlength="300" :label="__('Description')" />
    <x-form.select id="addReportForms" name="forms" multiple required :label="__('Forms')" :options="$formOptions" :placeholder="__('Choose forms')" :hint="__('The forms whose responses it charts.')" />
</x-dialog.modal>
