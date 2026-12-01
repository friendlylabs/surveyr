{{--
    A report's document as readers see it (the reading page, the preview, the public link): its title and description,
    the filters each form is counted through, then its sections (blank ones left out; with nothing to show, an empty
    state in the middle of the page): a title, the text, and the charts (one beside the text, more two
    across under it; on paper too). `query:{…}` tokens become a [data-report-query] span: resources/js/reports/index.js
    answers them with SurveyQL, or, with $answers given (the public link), they show the answers saved at publishing.
    $report, $document, $summaries (by chart id), $forms (by hash), $answers (null or [query => text]), $showTitle, $numbered (each heading
    with its number, matching the public link's contents).
--}}
@php
    $scope = $forms->map(fn ($form) => App\Support\SubmissionFilters::describe(App\Support\Reports\ReportData::filters($form), App\Support\Reports\ReportData::fields($form)))->filter();
    $editing = false;
    // sections added and never written in show nothing; with none left, the report says it's empty
    $shown = App\Support\Reports\Document::shown($document);
@endphp

@if (! $shown)
    @if ($showTitle ?? false)
        <header class="pc-report-head">
            <h1 class="pc-report-title">{{ $report->title }}</h1>
            @if ($report->description)<p class="pc-report-lead">{{ $report->description }}</p>@endif
        </header>
    @endif
    <div class="pc-report-empty" data-report>
        <x-empty icon="file-chart-column" :title="__('Nothing in this report yet')">
            <div class="max-w-xs">{{ ($canEdit ?? false) ? __('Give its sections some text or charts in the editor, then publish it.') : __('Its editors haven\'t written anything in it yet.') }}</div>
        </x-empty>
    </div>
@else
<article class="pc-report" data-report>
    {{-- in the app the page's own header carries the title and date; the public link has none, so it heads itself --}}
    @if ($showTitle ?? false)
        <header class="pc-report-head">
            <h1 class="pc-report-title">{{ $report->title }}</h1>
            @if ($report->description)<p class="pc-report-lead">{{ $report->description }}</p>@endif
        </header>
    @endif
    {{-- the filters each form is counted through, when there are any --}}
    @if ($scope->isNotEmpty())
        <div class="pc-viz-scope">
            @foreach ($scope as $formHash => $lines)
                @foreach ($lines as $line)
                    <span class="pc-badge pc-badge-neutral">@if ($forms->count() > 1){{ $forms[$formHash]->title }}: @endif{{ $line }}</span>
                @endforeach
            @endforeach
        </div>
    @endif

    @foreach ($shown as $index => $section)
        @php
            $paragraphs = App\Support\Reports\Document::paragraphs($section['body']);
            $split = count($section['charts']) === 1 && $paragraphs;
        @endphp
        <section class="pc-report-section" id="section-{{ $section['id'] }}" @if ($section['title'] !== '') aria-labelledby="sectionTitle-{{ $section['id'] }}" @endif>
            @if ($section['title'] !== '')
                <div class="pc-report-section-head">
                    @if ($numbered ?? false)<span class="pc-report-number" aria-hidden="true">{{ $index + 1 }}</span>@endif
                    <h2 id="sectionTitle-{{ $section['id'] }}" class="pc-report-heading">{{ $section['title'] }}</h2>
                </div>
            @endif

            <div @class(['pc-report-split' => $split, 'flex flex-col gap-3' => ! $split])>
                @if ($paragraphs)
                    <div class="flex min-w-0 flex-col gap-3">
                        @foreach ($paragraphs as $paragraph)
                            <p class="pc-report-text">{{ App\Support\Reports\Queries::html($paragraph, $answers) }}</p>
                        @endforeach
                    </div>
                @endif

                @if ($section['charts'])
                    <div @class(['pc-report-chart-one' => $split, 'pc-report-charts' => ! $split])>
                        @foreach ($section['charts'] as $place => $chart)
                            @include('app.reports.partials.card', ['summary' => $summaries[$chart['id']], 'titleId' => 'chartTitle-'.$chart['id']])
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endforeach
</article>
@endif
