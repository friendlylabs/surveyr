{{-- Adds a form the user can see to the report (ReportFormsController@store); $addableForms --}}
<x-dialog.modal id="addReportForm" :title="__('Add form')" :subtitle="__('Its questions can then be charted and queried')" :action="route('reports.forms.store', $report)" :submit="__('Add form')" data-pc-reset>
    @if ($addableForms->isEmpty())
        <p class="m-0 text-sm text-pc-text-2">{{ __('Every form you can see is already in this report.') }}</p>
    @else
        <x-form.select id="addReportFormSelect" name="form" required :label="__('Form')" :options="$addableForms" :placeholder="__('Choose a form')" />
    @endif
</x-dialog.modal>
