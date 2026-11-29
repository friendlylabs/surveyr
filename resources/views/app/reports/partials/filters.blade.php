{{--
    One form's filters in the report (ReportFormsController@update): when responses came in and rules on answers, as
    the responses page's filter panel builds them (pages/response-filters.js, in post mode); Apply saves them, and
    every chart and query of that form counts through them. $form, $panel, $loop
--}}
<x-dialog.offcanvas :id="'reportFilters-'.$form->hash" :title="__('Filter responses')" :subtitle="$form->title" :action="route('reports.forms.update', [$report, $form->hash])"
    data-filter-panel data-filter-mode="post" data-filter-config="reportFiltersConfig-{{ $form->hash }}">
    <input type="hidden" name="filters" value="">
    <x-form.date :id="'reportFilterDates'.$loop->index" name="from" end-name="to" :label="__('Submitted')" range :value="$panel['filters']['from']" :end-value="$panel['filters']['to']" />

    <div class="pc-filter-section">
        <div class="pc-filter-rules" data-filter-rules></div>
        <button type="button" class="pc-filter-insert" data-filter-add>
            <span><i class="fa-regular fa-plus" aria-hidden="true"></i>{{ __('Add rule') }}</span>
        </button>
    </div>

    <x-slot:footer>
        <button type="button" class="pc-btn pc-btn-ghost" data-filter-clear>{{ __('Clear') }}</button>
        <button type="submit" class="pc-btn pc-btn-primary ms-auto">{{ __('Apply') }}</button>
    </x-slot:footer>
</x-dialog.offcanvas>

<script type="application/json" id="reportFiltersConfig-{{ $form->hash }}">{!! json_encode([
    'fields' => $panel['fields'] ?: (object) [],
    'operators' => App\Support\SubmissionFilters::OPERATORS,
    'labels' => App\Support\SubmissionFilters::operatorLabels(),
    'filters' => $panel['filters'],
    'strings' => ['question' => __('Question'), 'value' => __('Value'), 'min' => __('Min'), 'max' => __('Max'), 'choose' => __('Choose…'), 'remove' => __('Remove rule')],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
