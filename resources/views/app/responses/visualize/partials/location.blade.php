{{--
    A Geo Location question: the map (drawn by resources/js/visualize/map.js from the summary's features, as pins and
    shapes or, with the density visual, as a shaded grid), the colour legend when the chart colours by a question, the
    figures (responses, points, total length, total area), and the latest locations, which the table visual shows in
    place of the map, named by the chart's label question when it has one. A pin, a shape or a row opens its response
    in the side panel (app/responses/partials/view, pages/responses.js).
--}}
@if ($summary['answered'])
    <div class="pc-viz-map-pane" data-viz-pane="map" @if ($visual === 'table') hidden @endif>
        <div class="pc-viz-map" data-viz-map role="region" aria-label="{{ __('Map of :title', ['title' => $summary['title']]) }}"></div>
        @if ($summary['colours'])
            <ul class="pc-viz-legend" aria-label="{{ __('Coloured by :question', ['question' => $summary['colourBy']['title']]) }}">
                @foreach ($summary['colours'] as $index => $colour)
                    <li>
                        <span class="pc-viz-legend-swatch" style="background: var({{ $colour['special'] ? '--color-pc-muted-3' : '--color-pc-chart-'.($index % 8 + 1) }})" aria-hidden="true"></span>
                        {{ $colour['label'] }} <span class="pc-mono text-pc-muted">{{ number_format($colour['count']) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($summary['mapped'] < $summary['shapes'])
            <p class="pc-viz-note">{{ __('The map shows the first :mapped of :shapes shapes; the figures count them all.', ['mapped' => number_format($summary['mapped']), 'shapes' => number_format($summary['shapes'])]) }}</p>
        @endif
    </div>

    @include('app.responses.visualize.partials.stats', ['figures' => array_values(array_filter([
        [number_format($summary['answered']), __('Responses')],
        [number_format($summary['points']), __('Points')],
        $summary['length'] > 0 ? [App\Support\SurveyAnswers::metres($summary['length']), __('Total length')] : null,
        $summary['area'] > 0 ? [App\Support\SurveyAnswers::squareMetres($summary['area']), __('Total area')] : null,
    ]))])

    <div @class(['pc-viz-data', 'sr-only' => $visual !== 'table']) data-viz-pane="table">
        <table class="pc-table pc-viz-table">
            <caption class="sr-only">{{ __('Latest locations') }}</caption>
            <thead>
                <tr>
                    <th scope="col">{{ __('Response') }}</th>
                    @if ($summary['captionBy'])
                        <th scope="col">{{ $summary['captionBy']['title'] }}</th>
                    @endif
                    <th scope="col">{{ __('Location') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($summary['latest'] as $location)
                    <tr>
                        <th scope="row" class="pc-viz-row-label">
                            <a href="{{ route('forms.responses', [$form, 'response' => $location['response']]) }}" data-pc-response-open="{{ $location['response'] }}">{{ $location['reference'] }}</a>
                        </th>
                        @if ($summary['captionBy'])
                            <td>{{ $location['caption'] ?? '—' }}</td>
                        @endif
                        <td>
                            {{ App\Support\SurveyAnswers::format($location['geometry'], ['type' => 'geolocation', 'choices' => []]) }}
                            @if (($location['geometry']['count'] ?? 1) > 1)
                                <span class="text-pc-muted">{{ trans_choice('(+:count more)|(+:count more)', $location['geometry']['count'] - 1) }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    <p class="pc-viz-none">{{ __('No locations yet.') }}</p>
@endif
