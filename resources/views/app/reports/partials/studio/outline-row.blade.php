{{-- A section's line in the studio's outline: its number and title; selects it, dragged to reorder. $section, $index --}}
<li draggable="true" data-studio-sortable="{{ $section['id'] }}">
    <button type="button" class="pc-studio-row pc-studio-outline-row" data-studio-select="section:{{ $section['id'] }}">
        <span class="pc-studio-number" data-studio-number>{{ $index + 1 }}</span>
        <span @class(['min-w-0 flex-1 truncate', 'text-pc-muted italic' => $section['title'] === '']) data-studio-outline-title="{{ $section['id'] }}">{{ $section['title'] !== '' ? $section['title'] : __('Untitled section') }}</span>
        <i class="fa-regular fa-grip-dots-vertical pc-studio-grip" aria-hidden="true"></i>
    </button>
</li>
