{{-- A workspace without forms: the first steps, the first opening the Forms page --}}
<section class="pc-card pc-dash-chart" aria-labelledby="dashStartTitle">
    <header class="pc-card-header">
        <h2 id="dashStartTitle" class="pc-section-title">{{ __('Get started') }}</h2>
    </header>
    <ol class="pc-card-body pc-section-list">
        @foreach ([
            ['pen-field', __('Create a form'), __('Start one from the Forms page, then add questions in the builder.'), route('forms')],
            ['share-nodes', __('Share its link'), __('Send the link, embed it, or collect with the Collect app.'), null],
            ['inbox', __('See the responses'), __('Filter, flag and export them, or chart them on Visualize.'), null],
        ] as $index => [$icon, $title, $text, $href])
            <li class="pc-section-row">
                <span class="pc-view-icon" aria-hidden="true"><i class="fa-regular fa-{{ $icon }} text-base"></i></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-pc-ink">{{ $index + 1 }}. {{ $title }}</span>
                    <span class="block text-xs text-pc-muted">{{ $text }}</span>
                </span>
                @if ($href)
                    <a href="{{ $href }}" class="pc-btn pc-btn-secondary pc-btn-sm">{{ __('Open Forms') }}</a>
                @endif
            </li>
        @endforeach
    </ol>
</section>
