{{--
    A shared report (Public\ReportsController@show): what's published, its charts drawn by resources/js/reports/index.js, the
    numbers in its text as saved at publishing. No app chrome; a Print button above it. Not indexed.
--}}
<x-layout-public :title="$report->title">
    @push('head')
        @vite('resources/js/reports/index.js')
    @endpush

    <div class="pc-report-public">
        <div class="pc-report-public-bar" data-viz-print-hide>
            <span class="text-xs text-pc-muted">{{ __('Shared report · :name', ['name' => config('app.name')]) }}</span>
            <button type="button" class="pc-btn pc-btn-secondary pc-btn-sm ms-auto" data-report-print>
                <i class="fa-regular fa-print" aria-hidden="true"></i>{{ __('Print') }}
            </button>
        </div>
        @include('app.reports.partials.document', ['editing' => false, 'showTitle' => true])
    </div>

    @include('app.reports.partials.config', ['dataUrl' => null])

    @push('body')
        {{-- the cards' visual menus and tooltips --}}
        <script src="@asset('assets/js/pc-tooltip.js')" defer></script>
        <script src="@asset('assets/js/pc-dropdown.js')" defer></script>
    @endpush
</x-layout-public>
