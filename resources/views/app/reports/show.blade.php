{{--
    A report as readers see it (ReportsController@show): what's published, its charts over each form's filtered
    responses and its text's live numbers (SurveyQL, resources/js/reports/index.js). Download makes it a PDF of 16:9 pages.
    Its editors open the editor or share it from here. As the editor's preview (ReportEditorController@preview,
    $previewing) it shows the draft instead, with the way back to the editor.
--}}
@php
    $previewing ??= false;
    $subtitle = match (true) {
        $previewing => __('Preview of the draft · not published'),
        (bool) $document => __('Published :date', ['date' => $report->published_at->format('j M Y, H:i')]),
        default => __('Not yet published'),
    };
@endphp
<x-layout-app :title="$report->title" :subtitle="$subtitle">
    @push('head')
        @vite('resources/js/reports/index.js')
    @endpush

    <x-slot:header>
        <div class="ms-auto flex items-center gap-2" data-viz-print-hide>
            @if ($document)
                <button type="button" @class(['pc-btn', 'pc-btn-secondary pc-btn-icon' => $canEdit, 'pc-btn-primary' => ! $canEdit]) data-report-pdf aria-label="{{ __('Download') }}" data-pc-tooltip="{{ __('Download') }}">
                    <i class="fa-regular fa-file-pdf" aria-hidden="true"></i>@unless ($canEdit)<span class="pc-btn-label">{{ __('Download') }}</span>@endunless
                </button>
            @endif
            @if ($canEdit && ! $previewing)
                <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-pc-trigger="modal" data-pc-target="#shareReport" aria-label="{{ __('Share') }}" data-pc-tooltip="{{ __('Share') }}">
                    <i class="fa-regular fa-link" aria-hidden="true"></i>
                </button>
            @endif
            @if ($canEdit)
                <a href="{{ route('reports.edit', $report) }}" class="pc-btn pc-btn-primary">{{ $previewing ? __('Back to editor') : __('Edit report') }}</a>
            @endif
        </div>
    </x-slot:header>

    @if ($document)
        @include('app.reports.partials.document', ['editing' => false])
    @else
        <div class="pc-report-empty">
            <x-empty icon="file-chart-column" :title="__('Not yet published')">
                <div class="max-w-xs">{{ $canEdit ? __('Write it in the editor, then publish it for its readers.') : __('Its editors haven\'t published it yet.') }}</div>
            </x-empty>
        </div>
    @endif

    @if ($canEdit && ! $previewing)
        @include('app.reports.partials.share')
    @endif

    @include('app.reports.partials.config')
</x-layout-app>
