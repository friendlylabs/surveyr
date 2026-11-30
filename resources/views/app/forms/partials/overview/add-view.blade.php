{{--
    New view, from the overview's filter button: a name, a line about it, and the filters (when responses came in, rules
    on answers; pages/response-filters.js builds the rows, in post mode) saved together as a view of the form
    (SubmissionViewsController@store, return=overview). The overview reloads with it in the Submissions table.
--}}
<x-dialog.offcanvas id="addView" :title="__('New view')" :subtitle="__('Everyone who can see this form can open it.')" :action="route('forms.views.store', $form)"
    data-filter-panel data-filter-mode="post" data-filter-config="addViewConfig">
    <input type="hidden" name="filters" value="">
    <input type="hidden" name="return" value="overview">
    <x-form.input id="addViewName" name="name" :label="__('Name')" maxlength="120" required autocomplete="off" :placeholder="__('Flagged for follow-up')" data-pc-autofocus />
    <x-form.input id="addViewDescription" name="description" :label="__('Description')" maxlength="300" autocomplete="off" :placeholder="__('What this view shows')" />
    <x-form.date id="addViewDates" name="from" end-name="to" :label="__('Submitted')" range />

    {{-- the add line shows when the rules are hovered or it has focus (always, faintly, on touch screens) --}}
    <div class="pc-filter-section">
        <div class="pc-filter-rules" data-filter-rules></div>
        <button type="button" class="pc-filter-insert" data-filter-add>
            <span><i class="fa-regular fa-plus" aria-hidden="true"></i>{{ __('Add rule') }}</span>
        </button>
    </div>

    <x-slot:footer>
        <button type="button" class="pc-btn pc-btn-ghost" data-pc-dismiss="offcanvas">{{ __('Cancel') }}</button>
        <button type="submit" class="pc-btn pc-btn-primary ms-auto">{{ __('Save view') }}</button>
    </x-slot:footer>
</x-dialog.offcanvas>

{{-- read by pages/response-filters.js: the questions a rule can use and its operators; no rules yet --}}
<script type="application/json" id="addViewConfig">{!! json_encode([
    'fields' => $fields ?: (object) [],
    'operators' => App\Support\SubmissionFilters::OPERATORS,
    'labels' => App\Support\SubmissionFilters::operatorLabels(),
    'filters' => ['from' => null, 'to' => null, 'rules' => []],
    'strings' => ['question' => __('Question'), 'value' => __('Value'), 'min' => __('Min'), 'max' => __('Max'), 'choose' => __('Choose…'), 'remove' => __('Remove rule')],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
