{{-- One named query in the Queries panel: its name, the SurveyQL and, under them, its answer (reports/index.js); $index, $query --}}
<div class="pc-filter-rule pc-report-expression" data-report-expression-item>
    <input name="queries[{{ $index }}][name]" value="{{ $query['name'] }}" maxlength="40" autocomplete="off" spellcheck="false" class="pc-input pc-mono" placeholder="{{ __('name') }}" aria-label="{{ __('Name') }}" aria-describedby="queries{{ $index }}NameError">
    <textarea name="queries[{{ $index }}][svql]" rows="1" maxlength="{{ App\Support\Reports\Queries::MAX_LENGTH }}" spellcheck="false" class="pc-textarea pc-mono" placeholder="{{ __('form | filter age >= 18 | count') }}" aria-label="{{ __('Query') }}">{{ $query['svql'] }}</textarea>
    <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-report-expression-remove aria-label="{{ __('Remove query') }}">
        <i class="fa-regular fa-xmark" aria-hidden="true"></i>
    </button>
    <div id="queries{{ $index }}NameError" class="pc-field-error col-span-full" hidden></div>
    <span class="pc-report-expression-answer" data-report-expression="{{ $query['name'] }}"></span>
</div>
