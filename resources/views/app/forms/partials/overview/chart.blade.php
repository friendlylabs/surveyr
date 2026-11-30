{{--
    The overview's first section: its figures (stats) beside, or above, the daily responses for the last 30 days
    ($daily, FormOverviewController::daily) as an area chart, at most 1080px wide; with no responses yet, the empty state
    alone, without the chart's heading.
--}}
<section class="pc-section pc-overview-top" @if ($stats['total']) aria-labelledby="formDailyTitle" @else aria-label="{{ __('Daily responses') }}" @endif>
    @include('app.forms.partials.overview.stats')

    <div class="pc-overview-chart">
        @if ($stats['total'])
            <header class="pc-section-header">
                <div class="min-w-0">
                    <h2 id="formDailyTitle" class="pc-section-title">{{ __('Daily responses') }}</h2>
                    <p class="pc-section-desc">{{ __('The last 30 days.') }}</p>
                </div>
            </header>
            <x-chart :label="__('Daily responses for the last 30 days')" :height="288" :options="[
                'chart' => ['type' => 'area'],
                'series' => [['name' => __('Responses'), 'data' => array_column($daily, 'count')]],
                'stroke' => ['curve' => 'smooth', 'width' => 2],
                'fill' => ['type' => 'gradient', 'gradient' => ['opacityFrom' => 0.3, 'opacityTo' => 0.02]],
                'xaxis' => [
                    'categories' => array_map(fn ($day) => $day['date']->format('j M'), $daily),
                    'tickAmount' => 6,
                    'labels' => ['rotate' => 0, 'hideOverlappingLabels' => true],
                    'tooltip' => ['enabled' => false],
                ],
                'yaxis' => ['min' => 0, 'forceNiceScale' => true, 'decimalsInFloat' => 0, 'labels' => ['minWidth' => 16]],
            ]" />
        @else
            <x-empty icon="chart-line" :title="__('No responses yet')">
                <div class="max-w-xs">{{ __('Share the form and the daily count shows up here.') }}</div>
            </x-empty>
        @endif
    </div>
</section>
