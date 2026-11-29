{{--
    Responses over time ($summary, $series): the total, the last 30 days against the 30 before, and a chart whose range
    switch (pages/dashboard.js) redraws it from the year of daily counts without a reload.
--}}
@php
    $change = $summary['previous'] ? (int) round(($summary['recent'] - $summary['previous']) / $summary['previous'] * 100) : null;
    $month = array_slice($series, -30);
@endphp

<section class="pc-card pc-dash-chart" aria-labelledby="dashResponsesTitle">
    <header class="pc-card-header">
        <h2 id="dashResponsesTitle" class="pc-section-title">{{ __('Responses') }}</h2>
        @if ($summary['total'])
            <div data-pc-tabs-group class="pc-segmented" role="tablist" aria-label="{{ __('Time range') }}" data-dash-range>
                @foreach (['30' => __('30 days'), '90' => __('90 days'), '365' => __('12 months')] as $days => $label)
                    <button type="button" data-pc-trigger="tabs" data-pc-value="{{ $days }}" @class(['pc-tab', 'pc-tab-active' => $days === '30']) role="tab"
                        aria-selected="{{ $days === '30' ? 'true' : 'false' }}" @unless ($days === '30') tabindex="-1" @endunless>{{ $label }}</button>
                @endforeach
            </div>
        @endif
    </header>

    <div class="pc-card-body">
        <div class="mb-4 flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <span class="pc-stat-value">{{ number_format($summary['total']) }}</span>
            <span class="text-[13px] text-pc-text-2">
                {{ __(':count in the last 30 days', ['count' => number_format($summary['recent'])]) }}
                @if ($change !== null)
                    · <span @class(['text-pc-success-ink' => $change >= 0, 'text-pc-danger-ink' => $change < 0])>{{ ($change > 0 ? '+' : '').$change }}%</span>
                    {{ __('against the 30 before') }}
                @endif
            </span>
        </div>

        @if ($summary['total'])
            <x-chart :label="__('Responses over time')" :height="288" data-dash-chart :options="[
                'chart' => ['type' => 'area'],
                'series' => [['name' => __('Responses'), 'data' => array_column($month, 'count')]],
                'stroke' => ['curve' => 'smooth', 'width' => 2],
                'fill' => ['type' => 'gradient', 'gradient' => ['opacityFrom' => 0.3, 'opacityTo' => 0.02]],
                'xaxis' => [
                    'categories' => array_map(fn ($day) => Carbon\CarbonImmutable::parse($day['date'])->translatedFormat('j M'), $month),
                    'tickAmount' => 6,
                    'labels' => ['rotate' => 0, 'hideOverlappingLabels' => true],
                    'tooltip' => ['enabled' => false],
                ],
                'yaxis' => ['min' => 0, 'forceNiceScale' => true, 'decimalsInFloat' => 0, 'labels' => ['minWidth' => 16]],
            ]" />
            <script type="application/json" data-dash-series>{!! json_encode($series, JSON_HEX_TAG) !!}</script>
        @else
            <x-empty icon="chart-line" :title="__('No responses yet')">
                <div class="max-w-xs">{{ __('Responses to any of your forms chart here over time.') }}</div>
            </x-empty>
        @endif
    </div>
</section>

@push('body')
    <script src="@asset('assets/js/pc-tabs.js')" defer></script>
    <script src="@asset('assets/js/pages/dashboard.js')" defer></script>
@endpush
