{{--
    A section on the studio's canvas: a head (its handle, dragged to reorder; its number; its title, typed in place;
    what it holds; copy and remove), its rich text edited in place (bold, lists, links…: reports/richtext.js; saved as
    it's typed into the hidden body field; its live numbers chips, and listed
    under it, answered by reports/index.js), its charts (beside the text when there's one, two across under it when there are
    more) and Attach chart. Clicking it selects it. $section, $index, $report, $summaries, $forms
--}}
@php
    $saveUrl = route('reports.sections.update', [$report, $section['id']]);
    $asked = collect(App\Support\Reports\Queries::pieces($section['body']))->pluck('query')->filter()->unique();
@endphp
<section class="pc-studio-section" id="section-{{ $section['id'] }}" data-studio-item="section:{{ $section['id'] }}" data-studio-sortable="{{ $section['id'] }}" aria-label="{{ $section['title'] ?: __('Untitled section') }}">
    <header class="pc-studio-section-head">
        <span class="pc-studio-handle" draggable="true" data-studio-handle aria-hidden="true" title="{{ __('Drag to reorder') }}">
            <i class="fa-regular fa-grip-dots-vertical" aria-hidden="true"></i>
        </span>
        <span class="pc-studio-number" data-studio-number>{{ $index + 1 }}</span>
        <input type="text" class="pc-studio-title" name="title" value="{{ $section['title'] }}" maxlength="{{ App\Support\Reports\Document::TITLE_MAX }}" autocomplete="off"
            placeholder="{{ __('Untitled section') }}" aria-label="{{ __('Section title') }}" data-studio-autosave="{{ $saveUrl }}" data-studio-section-title="{{ $section['id'] }}">
        <span class="pc-badge pc-badge-neutral flex-none">{{ $section['charts'] ? trans_choice(':count chart|:count charts', count($section['charts'])) : __('Text') }}</span>
        <div class="pc-viz-tools">
            <form method="POST" action="{{ route('reports.sections.duplicate', [$report, $section['id']]) }}" onsubmit="submitForm(event)">
                @csrf
                <button type="submit" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" aria-label="{{ __('Duplicate section') }}" data-pc-tooltip="{{ __('Duplicate section') }}">
                    <i class="fa-regular fa-copy text-base" aria-hidden="true"></i>
                </button>
            </form>
            <form method="POST" action="{{ route('reports.sections.destroy', [$report, $section['id']]) }}" onsubmit="submitForm(event)">
                @csrf
                <button type="submit" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" aria-label="{{ __('Remove section') }}" data-pc-tooltip="{{ __('Remove section') }}"
                    data-pc-confirm="{{ __('Remove this section?') }}" data-pc-confirm-text="{{ $section['charts'] ? __('Its text and charts leave the draft; readers keep seeing them until you publish.') : __('It leaves the draft; readers keep seeing it until you publish.') }}"
                    data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Remove') }}">
                    <i class="fa-regular fa-trash-can text-base" aria-hidden="true"></i>
                </button>
            </form>
        </div>
    </header>

    <div @class(['pc-studio-section-body', 'pc-report-split' => count($section['charts']) === 1])>
        <div class="pc-studio-text">
            {{-- the text as it reads, edited in place (resources/js/reports/richtext.js), which writes it to the hidden field the studio saves --}}
            <div class="pc-studio-body pc-studio-rich" contenteditable="true" role="textbox" aria-multiline="true" aria-label="{{ __('Section text') }}" spellcheck="true"
                data-rich-editor data-placeholder="{{ __('Write here. Select text to format it; type query:{…} to put in a live number, e.g. query:{:alias | count}.', ['alias' => $forms->first()?->pivot->alias ?? 'form']) }}">{{ App\Support\Reports\RichText::html($section['body'], null, editing: true) }}</div>
            <textarea name="body" maxlength="{{ App\Support\Reports\Document::BODY_MAX }}" hidden data-studio-autosave="{{ $saveUrl }}" data-rich-source>{{ $section['body'] }}</textarea>
            <div class="pc-studio-asked" data-studio-asked @if ($asked->isEmpty()) hidden @endif>
                @foreach ($asked as $query)
                    <span class="pc-studio-chip"><code class="pc-mono">{{ $query }}</code><span class="pc-report-query" data-report-query="{{ $query }}">…</span></span>
                @endforeach
            </div>
        </div>

        @if ($section['charts'])
            <div @class(['pc-report-charts' => count($section['charts']) > 1, 'pc-report-chart-one' => count($section['charts']) === 1])>
                @foreach ($section['charts'] as $place => $chart)
                    @include('app.reports.partials.card', ['summary' => $summaries[$chart['id']], 'titleId' => 'chartTitle-'.$chart['id'], 'editing' => true])
                @endforeach
            </div>
        @endif
    </div>

    <footer class="pc-studio-section-foot">
        <button type="button" class="pc-btn pc-btn-ghost pc-btn-sm" data-studio-attach="{{ route('reports.charts.store', [$report, $section['id']]) }}">
            <i class="fa-regular fa-chart-simple" aria-hidden="true"></i>{{ __('Attach chart') }}
        </button>
    </footer>
</section>
