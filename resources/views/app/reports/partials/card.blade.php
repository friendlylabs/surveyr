{{--
    One chart in a report: Visualize's card (its title and how many answered, the visual switch, a PNG download, then
    the kind's body from app.responses.visualize.partials) with the form it's of under the title when the report has
    more than one. In the editor, clicking it selects it (its settings in the inspector), the visual switched on it is
    kept, and a menu moves or removes it.
    $summary from App\Support\Reports\ReportData (named by the chart's id), $chart the document's chart, $section its
    section, $place its place there, $forms the report's forms by hash, $editing, $titleId.
--}}
@php
    $name = $summary['name'];
    $visual = $summary['visuals'][0];
    $answers = [];
    $chartForm = $forms->get($chart['form']);
    $charted = in_array($summary['kind'], ['choice', 'choices', 'boolean', 'rating', 'nps', 'number', 'ranking', 'matrix', 'grouped'], true);
    $icons = ['bar' => 'chart-bar', 'line' => 'chart-line', 'donut' => 'chart-pie', 'nps' => 'gauge', 'stacked' => 'chart-simple-horizontal', 'stacked100' => 'percent', 'table' => 'table', 'heat' => 'table-cells'];
    $labels = ['bar' => __('Bars'), 'line' => __('Line'), 'donut' => __('Donut'), 'nps' => __('Net Promoter Score'), 'stacked' => __('Stacked bars'), 'stacked100' => __('100% stacked bars'), 'table' => __('Table'), 'heat' => __('Heat table')];
@endphp

<article class="pc-viz-card" data-viz-card="{{ $name }}" aria-labelledby="{{ $titleId }}" @if ($editing) id="chart-{{ $name }}" data-studio-item="chart:{{ $name }}" data-visual-url="{{ route('reports.charts.visual', [$report, $name]) }}" @endif>
    <header class="pc-viz-head">
        <div class="min-w-0">
            <h3 id="{{ $titleId }}" class="pc-viz-title">{{ $summary['title'] }}</h3>
            @unless ($summary['kind'] === 'missing')
                <p class="pc-viz-meta">
                    @if ($forms->count() > 1 && $chartForm){{ $chartForm->title }} · @endif
                    {{ __(':answered of :total answered (:percent%)', ['answered' => number_format($summary['answered']), 'total' => number_format($summary['total']), 'percent' => $summary['percent']]) }}
                </p>
            @endunless
        </div>
        <div class="pc-viz-tools" data-viz-print-hide>
            @if (count($summary['visuals']) > 1)
                <div class="pc-dropdown">
                    <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="dropdown" data-pc-target="#visualMenu-{{ $name }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Show as') }}" data-pc-tooltip="{{ __('Show as') }}">
                        <i class="fa-regular fa-{{ $icons[$visual] }} text-base" aria-hidden="true" data-viz-visual-icon></i>
                    </button>
                    <div id="visualMenu-{{ $name }}" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                        @foreach ($summary['visuals'] as $option)
                            <button type="button" @class(['pc-dropdown-item w-full', 'pc-dropdown-item-active' => $option === $visual]) role="menuitemradio" data-pc-dismiss="dropdown" data-viz-visual="{{ $option }}" data-viz-icon="{{ $icons[$option] }}" aria-checked="{{ $option === $visual ? 'true' : 'false' }}">
                                <i class="fa-regular fa-{{ $icons[$option] }} text-base" aria-hidden="true"></i>{{ $labels[$option] }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($charted)
                <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-viz-png aria-label="{{ __('Download as image') }}" data-pc-tooltip="{{ __('Download as image') }}" @disabled(in_array($visual, ['table', 'heat'], true))>
                    <i class="fa-regular fa-image text-base" aria-hidden="true"></i>
                </button>
            @endif
            @if ($editing)
                <div class="pc-dropdown">
                    <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="dropdown" data-pc-target="#chartMenu-{{ $name }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Chart options') }}" data-pc-tooltip="{{ __('Chart options') }}">
                        <i class="fa-regular fa-ellipsis text-base" aria-hidden="true"></i>
                    </button>
                    <div id="chartMenu-{{ $name }}" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                        <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-studio-select="chart:{{ $name }}">
                            <i class="fa-regular fa-sliders text-base" aria-hidden="true"></i>{{ __('Settings') }}
                        </button>
                        @foreach (['up' => [__('Move back'), 'arrow-left'], 'down' => [__('Move forward'), 'arrow-right']] as $direction => [$label, $icon])
                            @continue(($direction === 'up' && $place === 0) || ($direction === 'down' && $place === count($section['charts']) - 1))
                            <form method="POST" action="{{ route('reports.charts.move', [$report, $name]) }}" onsubmit="submitForm(event)">
                                <input type="hidden" name="direction" value="{{ $direction }}">
                                <button type="submit" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown">
                                    <i class="fa-regular fa-{{ $icon }} text-base rtl:-scale-x-100" aria-hidden="true"></i>{{ $label }}
                                </button>
                            </form>
                        @endforeach
                        <div class="pc-dropdown-divider"></div>
                        <form method="POST" action="{{ route('reports.charts.destroy', [$report, $name]) }}" onsubmit="submitForm(event)">
                            <button type="submit" class="pc-dropdown-item pc-dropdown-item-danger w-full" role="menuitem" data-pc-dismiss="dropdown"
                                data-pc-confirm="{{ __('Remove this chart?') }}" data-pc-confirm-text="{{ __('It leaves the draft; readers keep seeing it until you publish.') }}"
                                data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Remove') }}">
                                <i class="fa-regular fa-trash-can text-base" aria-hidden="true"></i>{{ __('Remove') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </header>

    @if ($summary['kind'] === 'missing')
        <p class="pc-viz-note">{{ $chartForm ? __('This question is no longer in the form, or can no longer be charted. Edit the chart to pick another, or remove it.') : __('This chart\'s form is no longer in the report.') }}</p>
    @else
        @include('app.responses.visualize.partials.'.match ($summary['kind']) {
            'choice', 'choices', 'boolean' => 'choice',
            'rating', 'nps' => 'rating',
            'number' => 'numbers',
            'ranking' => 'ranking',
            'matrix' => 'matrix',
            'grouped' => 'grouped',
            default => 'count',
        }, ['form' => $chartForm])
    @endif
</article>
