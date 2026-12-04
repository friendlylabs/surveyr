{{--
    The studio's rail: the report's forms (each its colour, its filters' count; selecting one opens its settings in the
    inspector), the named queries with their answers (worked out by reports/index.js), and the outline: the sections in order,
    each selecting its section and dragged to reorder them; and the PDF's Design (its settings in the inspector).
    $forms, $panels, $document, $report
--}}
<aside class="pc-studio-rail" aria-label="{{ __('Outline') }}">
    <div class="pc-studio-pane">
        <div class="pc-studio-group">
            <div class="pc-studio-group-head">
                <span class="pc-studio-kicker">{{ __('Forms') }}</span>
                @if ($forms->count() < App\Models\Report::MAX_FORMS)
                    <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="modal" data-pc-target="#addReportForm" aria-label="{{ __('Add form') }}" data-pc-tooltip="{{ __('Add form') }}">
                        <i class="fa-regular fa-plus" aria-hidden="true"></i>
                    </button>
                @endif
            </div>
            <ul class="pc-studio-list">
                @foreach ($forms as $formHash => $form)
                    @php($filterCount = App\Support\SubmissionFilters::count($panels[$formHash]['filters']))
                    <li>
                        <button type="button" class="pc-studio-row" data-studio-select="form:{{ $formHash }}">
                            <span class="pc-studio-dot pc-studio-dot-{{ $panels[$formHash]['colour'] }}" aria-hidden="true"></span>
                            <span class="min-w-0 flex-1 truncate">{{ $form->title }}</span>
                            @if ($filterCount)
                                <span class="pc-studio-count" data-pc-tooltip="{{ trans_choice(':count filter|:count filters', $filterCount) }}"><i class="fa-regular fa-filter" aria-hidden="true"></i>{{ $filterCount }}</span>
                            @endif
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="pc-studio-group">
            <div class="pc-studio-group-head">
                <span class="pc-studio-kicker">{{ __('Queries') }}</span>
                <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="offcanvas" data-pc-target="#reportQueries" aria-label="{{ __('Edit queries') }}" data-pc-tooltip="{{ __('Edit queries') }}">
                    <i class="fa-regular fa-pen" aria-hidden="true"></i>
                </button>
            </div>
            @if ($report->queryList())
                <ul class="pc-studio-list">
                    @foreach ($report->queryList() as $query)
                        <li class="pc-studio-query" title="{{ $query['svql'] }}">
                            <code class="pc-mono min-w-0 flex-1 truncate">{{ $query['name'] }}</code>
                            <span class="pc-studio-value" data-report-expression="{{ $query['name'] }}">…</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="pc-studio-note">{{ __('Name a SurveyQL query here to use it in the text as query:{name}.') }}</p>
            @endif
        </div>

        <div class="pc-studio-group pc-studio-group-grow">
            <div class="pc-studio-group-head">
                <span class="pc-studio-kicker">{{ __('Outline') }}</span>
            </div>
            <ol class="pc-studio-list" data-studio-outline>
                @foreach ($document['sections'] as $index => $section)
                    @include('app.reports.partials.studio.outline-row')
                @endforeach
            </ol>
            <p class="pc-studio-note" data-studio-outline-empty @if ($document['sections']) hidden @endif>{{ __('No sections yet.') }}</p>
        </div>

        <div class="pc-studio-group">
            <ul class="pc-studio-list">
                <li>
                    <button type="button" class="pc-studio-row" data-studio-select="design">
                        <i class="fa-regular fa-palette w-4 text-center text-pc-muted" aria-hidden="true"></i>
                        <span class="min-w-0 flex-1 truncate">{{ __('Design') }}</span>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</aside>
