{{-- The count tiles, each opening its list ($counts); their icons in one ink colour --}}
<div class="grid grid-cols-2 gap-5 md:grid-cols-4">
    @foreach ([
        ['pen-field', __('Forms'), $counts['forms'], route('forms')],
        ['folders', __('Spaces'), $counts['spaces'], route('spaces')],
        ['server', __('Zones'), $counts['zones'], route('zones')],
        ['rectangle-history', __('Reports'), $counts['reports'], route('reports')],
    ] as [$icon, $label, $count, $href])
        <a href="{{ $href }}" class="pc-card pc-dash-tile">
            <i class="fa-duotone fa-{{ $icon }} pc-dash-tile-icon text-pc-ink" aria-hidden="true"></i>
            <p class="pc-stat-label mt-0">{{ $label }}</p>
            <span class="pc-stat-value">{{ number_format($count) }}</span>
            <i class="fa-duotone fa-{{ $icon }} pc-dash-tile-mark" aria-hidden="true"></i>
        </a>
    @endforeach
</div>
