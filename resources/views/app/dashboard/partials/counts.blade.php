{{-- The count tiles, each opening its list ($counts) --}}
<div class="grid grid-cols-2 gap-5 xl:grid-cols-4">
    @foreach ([
        ['pen-field', 'brand', __('Forms'), $counts['forms'], route('forms')],
        ['folders', 'info', __('Spaces'), $counts['spaces'], route('spaces')],
        ['server', 'warning', __('Zones'), $counts['zones'], route('zones')],
        ['rectangle-history', 'success', __('Reports'), $counts['reports'], route('reports')],
    ] as [$icon, $tone, $label, $count, $href])
        <a href="{{ $href }}" class="pc-card pc-dash-tile">
            <i class="fa-duotone fa-{{ $icon }} pc-dash-tile-icon text-pc-{{ $tone }}" aria-hidden="true"></i>
            <p class="pc-stat-label mt-0">{{ $label }}</p>
            <span class="pc-stat-value">{{ number_format($count) }}</span>
            <i class="fa-duotone fa-{{ $icon }} pc-dash-tile-mark" aria-hidden="true"></i>
        </a>
    @endforeach
</div>
