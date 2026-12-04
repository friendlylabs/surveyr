{{--
    The report editor (ReportEditorController@edit), a studio of three panes: the rail (the forms with their filters,
    the named queries with their answers, the outline, dragged to reorder), the canvas (the sections as readers will see
    them, titles and text typed in place and saved as they're typed, charts beside or under the text) and the inspector
    (the selected section, chart or form's settings). The header holds the rail's toggle, Discard (with changes to
    throw away), Preview (the draft as readers will see it; with nothing new, the report itself in a new tab) and
    Publish, which is the save state too: primary while there are changes to publish, at rest otherwise (it publishes
    in place, with the text's query answers as this page worked them out). The report's details, sharing and
    deleting are on the reports list. resources/js/reports/index.js runs it.
--}}
<x-layout-app :title="$report->title" :contained-layout="false"
    :subtitle="trans_choice(':count form|:count forms', $forms->count()).' · '.trans_choice(':count section|:count sections', count($document['sections']))">
    @push('head')
        @vite('resources/js/reports/index.js')
    @endpush

    <x-slot:header>
        <div class="ms-auto flex items-center gap-2">
            <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon max-lg:hidden" data-studio-toggle="rail" aria-pressed="true" aria-label="{{ __('Outline') }}" data-pc-tooltip="{{ __('Outline') }}">
                <i class="fa-regular fa-sidebar" aria-hidden="true"></i>
            </button>
            {{-- shown once the report is published and the draft has changes to throw away (reports/studio.js keeps it so) --}}
            <form method="POST" action="{{ route('reports.discard', $report) }}" onsubmit="submitForm(event)" data-studio-discard @unless ($report->published_at && $unpublished) hidden @endunless>
                @csrf
                <button type="submit" class="pc-btn pc-btn-secondary pc-btn-icon" aria-label="{{ __('Discard changes') }}" data-pc-tooltip="{{ __('Discard changes') }}"
                    data-pc-confirm="{{ __('Discard your changes?') }}" data-pc-confirm-text="{{ __('The draft goes back to what readers see now.') }}" data-pc-confirm-icon="warning" data-pc-confirm-button="{{ __('Discard') }}">
                    <i class="fa-regular fa-rotate-left" aria-hidden="true"></i>
                </button>
            </form>
            {{-- with changes, the draft as readers will see it (Preview); with none, the published report in a new tab --}}
            <a href="{{ $unpublished ? route('reports.preview', $report) : route('reports.show', $report) }}" @unless ($unpublished) target="_blank" rel="noopener" @endunless
                class="pc-btn pc-btn-secondary pc-btn-icon" aria-label="{{ $unpublished ? __('Preview') : __('Open report') }}" data-pc-tooltip="{{ $unpublished ? __('Preview') : __('Open report') }}"
                data-studio-preview data-preview-url="{{ route('reports.preview', $report) }}" data-report-url="{{ route('reports.show', $report) }}"
                data-preview-label="{{ __('Preview') }}" data-report-label="{{ __('Open report') }}">
                <i class="fa-regular fa-play" aria-hidden="true"></i>
            </a>
            {{-- primary only while the draft has changes readers don't see; published as it stands, it rests --}}
            <button type="submit" form="publishReport" @class(['pc-btn', 'pc-btn-primary' => $unpublished, 'pc-btn-secondary' => ! $unpublished]) data-studio-publish @disabled(! $unpublished)>
                <i class="fa-regular fa-paper-plane" aria-hidden="true"></i><span class="pc-btn-label">{{ __('Publish') }}</span>
            </button>
        </div>
    </x-slot:header>

    <div class="pc-studio" data-studio data-order-url="{{ route('reports.sections.order', $report) }}" data-published="{{ $report->published_at ? 1 : 0 }}">
        @include('app.reports.partials.studio.rail')

        <main class="pc-studio-canvas" data-studio-canvas>
            <div class="pc-studio-page" data-report>
                @foreach ($document['sections'] as $index => $section)
                    @include('app.reports.partials.studio.section')
                @endforeach

                {{-- the add line, as for Visualize's rules and items (reports/studio.js draws the new section at once and saves
                     it behind); with no sections yet, the whole canvas adds one --}}
                <form method="POST" action="{{ route('reports.sections.store', $report) }}" onsubmit="submitForm(event)" @class(['pc-studio-add', 'flex flex-1' => ! $document['sections']]) @if ($document['sections']) data-studio-add-section @endif>
                    @csrf
                    @if ($document['sections'])
                        <button type="submit" class="pc-filter-insert">
                            <span><i class="fa-regular fa-plus" aria-hidden="true"></i>{{ __('Add section') }}</span>
                        </button>
                    @else
                        <button type="submit" class="pc-studio-blank">
                            <x-empty icon="file-pen" :title="__('No sections yet')">
                                <div class="max-w-xs">{{ __('Click anywhere here to add the first section.') }}</div>
                            </x-empty>
                        </button>
                    @endif
                </form>
            </div>
        </main>

        @include('app.reports.partials.studio.inspector')
    </div>

    {{-- Publish posts the text's answers as this page shows them, in place (reports/studio.js) --}}
    <form id="publishReport" method="POST" action="{{ route('reports.publish', $report) }}" hidden>
        @csrf
        <input type="hidden" name="answers" value="">
    </form>

    {{-- a new section as the studio draws it before it's saved: its card, outline line and inspector block (__id__ is
         the id the page gives it) --}}
    @php($blank = ['id' => '__id__', 'title' => '', 'body' => '', 'charts' => []])
    <template data-studio-new-section>
        @include('app.reports.partials.studio.section', ['section' => $blank, 'index' => 0])
        @include('app.reports.partials.studio.outline-row', ['section' => $blank, 'index' => 0])
        @include('app.reports.partials.studio.inspect-section', ['section' => $blank, 'index' => 0])
    </template>

    @include('app.reports.partials.studio.picker')
    @include('app.reports.partials.studio.rich-bar')
    @include('app.reports.partials.studio.add-form')
    @include('app.reports.partials.queries')
    @foreach ($forms as $formHash => $form)
        @include('app.reports.partials.chart-panels', ['panel' => $panels[$formHash]])
        @include('app.reports.partials.filters', ['panel' => $panels[$formHash]])
    @endforeach

    @include('app.reports.partials.config', ['editing' => true])

    @push('body')
        <script src="@asset('assets/js/pages/response-filters.js')" defer></script>
        {{-- the Design panel's "on every page" switch --}}
        <script src="@asset('assets/js/pc-toggle.js')" defer></script>
    @endpush
</x-layout-app>
