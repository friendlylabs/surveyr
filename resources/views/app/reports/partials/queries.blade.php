{{--
    The report's SurveyQL (ReportFormsController@queries): the forms by the names queries use, then named expressions
    the text can call by name (query:{name}), each answered beside it as the report's data stands (resources/js/reports/index.js).
--}}
<x-dialog.offcanvas id="reportQueries" :title="__('Queries')" :subtitle="__('Live numbers in the text, with SurveyQL')" :action="route('reports.queries', $report)" :submit="__('Save queries')" size="lg">
    <div class="flex flex-col gap-1.5">
        <span class="pc-label">{{ __('Forms') }}</span>
        <ul class="pc-report-sources">
            @foreach ($forms as $form)
                <li><code class="pc-mono">{{ $form->pivot->alias }}</code><span class="truncate text-pc-muted">{{ $form->title }}</span><span class="ms-auto text-xs text-pc-muted" data-report-source="{{ $form->pivot->alias }}"></span></li>
            @endforeach
        </ul>
        <p class="pc-field-hint">{{ __('Write a query in the text as query:{…}, e.g. query:{:alias | count}. Each form counts through its filters. Rename a form in the Forms panel.', ['alias' => $forms->first()?->pivot->alias ?? 'form']) }}</p>
    </div>

    <div class="flex flex-col gap-1.5">
        <span class="pc-label">{{ __('Named queries') }}</span>
        <div class="pc-filter-section">
            <div class="pc-filter-rules" data-report-expressions>
                @foreach ($report->queryList() as $index => $query)
                    @include('app.reports.partials.query-row', ['index' => $index, 'query' => $query])
                @endforeach
            </div>
            <button type="button" class="pc-filter-insert" data-report-expression-add>
                <span><i class="fa-regular fa-plus" aria-hidden="true"></i>{{ __('Add query') }}</span>
            </button>
        </div>
        <p class="pc-field-hint">{{ __('A named query is used in the text by its name, e.g. query:{adults}, and can build on the ones above it.') }}</p>
        <template data-report-expression-row>
            @include('app.reports.partials.query-row', ['index' => '__index__', 'query' => ['name' => '', 'svql' => '']])
        </template>
    </div>
</x-dialog.offcanvas>
