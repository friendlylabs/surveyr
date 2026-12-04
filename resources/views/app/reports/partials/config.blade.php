{{--
    Read by resources/js/reports/index.js: the charts' summaries (drawn by the analytics engine), where the queries' data
    comes from ($dataUrl: none when the text asks nothing, nor on the public link, which shows saved answers), the
    chart panels' lists, the page's strings and what Download puts in the PDF. The hex flags keep a "</script>" in an answer from closing this tag.
--}}
<script type="application/json" id="reportConfig">{!! json_encode([
    'summaries' => array_values($summaries ?? []),
    'dataUrl' => $dataUrl ?? null,
    'editing' => (bool) ($editing ?? false),
    'surveyql' => asset('assets/js/vendor/surveyql/surveyql.min.js'),
    'groupedVisuals' => ['single' => App\Support\Analytics\ChartRules::groupedVisuals('numbers', 1), 'multi' => App\Support\Analytics\ChartRules::groupedVisuals('numbers', 2), 'split' => App\Support\Analytics\ChartRules::groupedVisuals('split', 0)],
    'maxSeries' => App\Support\Analytics\ChartRules::MAX_SERIES,
    'strings' => [
        'responses' => __('Responses'),
        'answered' => __('Answered'),
        'averagePosition' => __('Average position'),
        'detractors' => __('Detractors'),
        'passives' => __('Passives'),
        'promoters' => __('Promoters'),
        'otherValues' => __('Other values'),
        'chart' => ['bar' => __('Bar chart'), 'line' => __('Line chart'), 'donut' => __('Donut chart'), 'nps' => __('Net Promoter Score'), 'stacked' => __('Stacked bar chart'), 'stacked100' => __('100% stacked bar chart')],
        'visuals' => ['' => __('Default'), 'bar' => __('Bars'), 'line' => __('Line'), 'donut' => __('Donut'), 'nps' => __('Net Promoter Score'), 'stacked' => __('Stacked bars'), 'stacked100' => __('100% stacked bars'), 'table' => __('Table'), 'heat' => __('Heat table'), 'files' => __('Files'), 'stats' => __('Figures')],
        'highest' => __('highest: :label, :percent%'),
        'answeredOf' => __(':answered of :total answered'),
        'responsesCount' => __(':count responses'),
        'limited' => __('newest :count only'),
        'queryFailed' => __('This query couldn\'t be answered: :reason'),
        'notOneLine' => __('the answer is more than one line'),
        'noEngine' => __('SurveyQL couldn\'t be loaded'),
        'copied' => __('Link copied'),
        'notSaved' => __('Your last change wasn\'t saved; trying again.'),
        'blankTitle' => __('A section is still blank'),
        'blankText' => __('Section :number has no title, text or charts. Write in it or remove it, then publish.'),
        'blankOk' => __('Got it'),
    ],
    // Download (resources/js/reports/pdf): the cover's lines, the report's design and the document's words
    'pdf' => [
        'look' => App\Support\Reports\Look::of($report),
        'title' => $report->title,
        'description' => $report->description,
        'published' => $report->published_at ? __('Published :date', ['date' => $report->published_at->format('j M Y')]) : __('Not yet published'),
        'sources' => ($forms ?? collect())->isNotEmpty() ? __('Based on :forms', ['forms' => $forms->pluck('title')->join(', ')]) : null,
        'creator' => config('app.name'),
        'strings' => [
            'contents' => __('Contents'),
            'continued' => __('(continued)'),
            'section' => __('Section :number'),
            'page' => __('Page :page of :pages'),
            'moreRows' => __(':count more rows'),
            'failed' => __('The PDF couldn\'t be made. Try again.'),
        ],
    ],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
