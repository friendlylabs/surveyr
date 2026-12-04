{{--
    The studio's inspector: the settings of what's selected (reports/index.js shows one block, by data-studio-inspect):
      section: what it holds, its charts (each selects that chart), Attach chart, copy and remove;
      chart:   its form, Visualize's chart fields (filled from the chart, saved with Save chart), move and remove;
      form:    its name in queries, its filters (their own panel) and taking it out of the report;
      design:  the PDF's accent and cover pattern (studio/inspect-design).
    $document, $forms, $panels, $summaries, $report
--}}
<aside class="pc-studio-inspector" aria-label="{{ __('Inspector') }}">
    <div class="pc-studio-pane">
        {{-- nothing selected: the inspector folds away (reports/studio.js) --}}
        <div class="pc-studio-inspect" data-studio-inspect="none" hidden></div>

        @foreach ($document['sections'] as $index => $section)
            @include('app.reports.partials.studio.inspect-section')

            @foreach ($section['charts'] as $place => $chart)
                @php
                    $chartForm = $forms->get($chart['form']);
                    $rules = $chart['rules'];
                    $fields = $chart['kind'] === 'grouped'
                        ? ['kind' => 'grouped', ...array_intersect_key($rules, array_flip(['label', 'mode', 'series', 'split', 'visual', 'sort', 'limit'])), 'title' => $chart['title']]
                        : ['kind' => 'question', 'question' => $rules['question'] ?? '', 'visual' => $rules['visual'] ?? '', 'sort' => $rules['sort'] ?? 'form', 'limit' => $rules['limit'] ?? 0, 'title' => $chart['title']];
                @endphp
                <div class="pc-studio-inspect" data-studio-inspect="chart:{{ $chart['id'] }}" hidden>
                    <div class="pc-studio-inspect-head">
                        <button type="button" class="pc-btn pc-btn-ghost pc-btn-sm -ms-1.5" data-studio-select="section:{{ $section['id'] }}">
                            <i class="fa-regular fa-chevron-left rtl:-scale-x-100" aria-hidden="true"></i>{{ $section['title'] !== '' ? Str::limit($section['title'], 28) : __('Section :number', ['number' => $index + 1]) }}
                        </button>
                    </div>
                    <p class="m-0 text-[15px] font-semibold text-pc-ink">{{ $summaries[$chart['id']]['title'] }}</p>
                    @if ($chartForm)
                        <p class="pc-studio-note flex items-center gap-1.5"><span class="pc-studio-dot pc-studio-dot-{{ $panels[$chart['form']]['colour'] }}" aria-hidden="true"></span>{{ $chartForm->title }}</p>
                        <div class="pc-studio-chart-form" data-viz-chart-form data-viz-question-visuals="{{ json_encode($panels[$chart['form']]['visuals'] ?: (object) []) }}" data-viz-chart-fields="{{ json_encode($fields) }}">
                            <form method="POST" action="{{ route('reports.charts.update', [$report, $chart['id']]) }}" onsubmit="submitForm(event)" class="flex flex-col gap-4" novalidate>
                                @csrf
                                @include('app.responses.visualize.partials.chart-fields', ['prefix' => 'chart'.$chart['id'], 'chartable' => $panels[$chart['form']]['chartable'], 'groupable' => $panels[$chart['form']]['groupable']])
                                <button type="submit" class="pc-btn pc-btn-primary self-start">{{ __('Save chart') }}</button>
                            </form>
                        </div>
                    @else
                        <p class="pc-studio-note">{{ __('This chart\'s form is no longer in the report.') }}</p>
                    @endif

                    <div class="pc-studio-inspect-foot">
                        @foreach (['up' => [__('Move back'), 'arrow-left'], 'down' => [__('Move forward'), 'arrow-right']] as $direction => [$label, $icon])
                            <form method="POST" action="{{ route('reports.charts.move', [$report, $chart['id']]) }}" onsubmit="submitForm(event)">
                                @csrf
                                <input type="hidden" name="direction" value="{{ $direction }}">
                                <button type="submit" class="pc-btn pc-btn-secondary pc-btn-icon pc-btn-sm" aria-label="{{ $label }}" data-pc-tooltip="{{ $label }}"
                                    @disabled(($direction === 'up' && $place === 0) || ($direction === 'down' && $place === count($section['charts']) - 1))>
                                    <i class="fa-regular fa-{{ $icon }} rtl:-scale-x-100" aria-hidden="true"></i>
                                </button>
                            </form>
                        @endforeach
                        <form method="POST" action="{{ route('reports.charts.destroy', [$report, $chart['id']]) }}" onsubmit="submitForm(event)" class="ms-auto">
                            @csrf
                            <button type="submit" class="pc-btn pc-btn-ghost pc-btn-sm text-pc-danger" data-pc-confirm="{{ __('Remove this chart?') }}" data-pc-confirm-text="{{ __('It leaves the draft; readers keep seeing it until you publish.') }}" data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Remove') }}">
                                <i class="fa-regular fa-trash-can" aria-hidden="true"></i>{{ __('Remove chart') }}
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        @endforeach

        @foreach ($forms as $formHash => $form)
            @php($panel = $panels[$formHash])
            <div class="pc-studio-inspect" data-studio-inspect="form:{{ $formHash }}" hidden>
                <div class="pc-studio-inspect-head">
                    <span class="pc-studio-kicker">{{ __('Form') }}</span>
                </div>
                <p class="m-0 flex items-center gap-2 text-[15px] font-semibold text-pc-ink"><span class="pc-studio-dot pc-studio-dot-{{ $panel['colour'] }}" aria-hidden="true"></span>{{ $form->title }}</p>
                <a href="{{ route('forms.show', $form) }}" class="pc-studio-note">{{ __('Open the form') }} <i class="fa-regular fa-arrow-up-right-from-square text-[10px]" aria-hidden="true"></i></a>

                <form method="POST" action="{{ route('reports.forms.update', [$report, $formHash]) }}" onsubmit="submitForm(event)" novalidate>
                    @csrf
                    <label class="pc-label" for="formAlias-{{ $formHash }}">{{ __('Name in queries') }}</label>
                    <div class="flex items-start gap-2">
                        <input id="formAlias-{{ $formHash }}" name="alias" value="{{ $form->pivot->alias }}" maxlength="40" autocomplete="off" spellcheck="false" class="pc-input pc-mono" aria-describedby="formAlias-{{ $formHash }}Error">
                        <button type="submit" class="pc-btn pc-btn-secondary pc-btn-icon" aria-label="{{ __('Rename') }}" data-pc-tooltip="{{ __('Rename') }}">
                            <i class="fa-regular fa-check" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div id="formAlias-{{ $formHash }}Error" class="pc-field-error" hidden></div>
                    <div class="pc-field-hint">{{ __('e.g. query:{:alias | count}', ['alias' => $form->pivot->alias]) }}</div>
                </form>

                <div class="flex flex-col gap-1.5">
                    <span class="pc-label">{{ __('Responses counted') }}</span>
                    @if ($panel['filterLines'])
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($panel['filterLines'] as $line)
                                <span class="pc-badge pc-badge-neutral">{{ $line }}</span>
                            @endforeach
                        </div>
                    @else
                        <p class="pc-studio-note">{{ __('All active responses.') }}</p>
                    @endif
                    <button type="button" class="pc-btn pc-btn-secondary pc-btn-sm self-start" data-pc-trigger="offcanvas" data-pc-target="#reportFilters-{{ $formHash }}">
                        <i class="fa-regular fa-filter" aria-hidden="true"></i>{{ __('Filter responses') }}
                    </button>
                </div>

                @if ($forms->count() > 1)
                    <div class="pc-studio-inspect-foot">
                        <form method="POST" action="{{ route('reports.forms.destroy', [$report, $formHash]) }}" onsubmit="submitForm(event)" class="ms-auto">
                            @csrf
                            <button type="submit" class="pc-btn pc-btn-ghost pc-btn-sm text-pc-danger"
                                data-pc-confirm="{{ __('Take :title out of the report?', ['title' => $form->title]) }}" data-pc-confirm-text="{{ __('Its charts leave the draft too; the form and its responses stay.') }}"
                                data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Take out') }}">
                                <i class="fa-regular fa-xmark" aria-hidden="true"></i>{{ __('Take out of report') }}
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach

        @include('app.reports.partials.studio.inspect-design')
    </div>
</aside>
