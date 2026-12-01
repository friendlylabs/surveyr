{{--
    A shared report (Public\ReportsController@show): what's published, its charts drawn by resources/js/reports/index.js, the
    numbers in its text as saved at publishing. No app chrome: the report heads itself in a band across the page (title,
    description, theme, Download), a contents rail beside it follows the reader through its sections (a strip across the top on a narrow
    screen), and a footer says when its figures are from. Not indexed.
--}}
@php
    $shown = App\Support\Reports\Document::shown($document ?? ['sections' => []]);
    $sectionLabel = fn (array $section, int $index) => $section['title'] !== '' ? $section['title'] : __('Section :number', ['number' => $index + 1]);
@endphp
<x-layout-public :title="$report->title">
    @push('head')
        @vite('resources/js/reports/index.js')
    @endpush

    <header class="pc-report-public-band">
        <div class="pc-report-public-head">
            <div class="flex min-w-0 flex-col gap-2">
                <h1 class="pc-report-title">{{ $report->title }}</h1>
                @if ($report->description)<p class="pc-report-lead">{{ $report->description }}</p>@endif
            </div>
            <div class="pc-report-public-actions" data-viz-print-hide>
                <x-theme-picker />
                <button type="button" class="pc-btn pc-btn-primary" data-report-pdf>
                    <i class="fa-regular fa-file-pdf" aria-hidden="true"></i><span class="pc-btn-label">{{ __('Download') }}</span>
                </button>
            </div>
        </div>
    </header>

    <div class="pc-report-public">
        <div @class(['pc-report-public-body', 'has-contents' => count($shown) > 1])>
            @if (count($shown) > 1)
                <nav class="pc-report-contents" aria-label="{{ __('Contents') }}" data-report-contents data-viz-print-hide>
                    <p class="pc-report-contents-title">{{ __('Contents') }}</p>
                    <ol>
                        @foreach ($shown as $index => $section)
                            <li>
                                <a href="#section-{{ $section['id'] }}" class="pc-report-contents-link" data-report-contents-link="section-{{ $section['id'] }}">
                                    <span class="pc-report-number">{{ $index + 1 }}</span>
                                    <span class="min-w-0 truncate">{{ $sectionLabel($section, $index) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ol>
                </nav>
            @endif

            <div class="min-w-0">
                @include('app.reports.partials.document', ['editing' => false, 'showTitle' => false, 'numbered' => count($shown) > 1])
            </div>
        </div>

    </div>

    <footer class="pc-report-public-foot">
        <p>{{ __('Figures as published on :date. Individual responses aren\'t shared.', ['date' => $report->published_at->format('j M Y, H:i')]) }}</p>
    </footer>

    @include('app.reports.partials.config', ['dataUrl' => null])

    @push('body')
        {{-- the cards' visual menus and tooltips, the theme toggle, and the toast should the PDF fail --}}
        <script src="@asset('assets/js/pc-tooltip.js')" defer></script>
        <script src="@asset('assets/js/pc-dropdown.js')" defer></script>
        <script src="@asset('assets/js/pc-theme.js')" defer></script>
        <script src="@asset('assets/js/pc-toast.js')" defer></script>
    @endpush
</x-layout-public>
