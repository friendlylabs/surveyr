{{--
    How the form's active responses are flagged ($flagStats, FormOverviewController::flagStats): a column per flag in its
    colour, then Unflagged.
--}}
@php
    $rows = collect($flagStats['items'])->map(fn (array $flag) => ['label' => $flag['label'], 'count' => $flag['count'], 'color' => $flag['color']])
        ->push(['label' => __('Unflagged'), 'count' => $flagStats['unflagged'], 'color' => '--color-pc-muted-3']);
@endphp
<x-section id="formFlags" :title="__('Flags')" :description="__('How responses have been flagged.')">
    @if ($stats['total'])
        <x-chart :label="__('Responses by flag')" :height="260" :options="[
            'chart' => ['type' => 'bar'],
            'series' => [['name' => __('Responses'), 'data' => $rows->pluck('count')->all()]],
            'colors' => $rows->pluck('color')->all(),
            'plotOptions' => ['bar' => ['distributed' => true, 'columnWidth' => '45%', 'borderRadius' => 4]],
            'legend' => ['show' => false],
            'dataLabels' => ['enabled' => false],
            'xaxis' => ['categories' => $rows->pluck('label')->all(), 'labels' => ['rotate' => 0, 'hideOverlappingLabels' => false, 'trim' => true]],
            // counts: whole numbers from 0
            'yaxis' => ['min' => 0, 'forceNiceScale' => true, 'decimalsInFloat' => 0, 'labels' => ['minWidth' => 16]],
        ]" />
    @else
        <x-empty icon="bookmark" :title="__('No responses yet')">
            <div class="max-w-xs">{{ __('Flags show up here once responses come in and are reviewed.') }}</div>
        </x-empty>
    @endif
</x-section>
