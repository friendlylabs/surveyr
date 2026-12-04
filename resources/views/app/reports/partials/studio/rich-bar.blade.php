{{--
    The rich text editor's floating bar (resources/js/reports/richtext.js): over a selection in a section's text, the
    marks (with their shortcuts), a link, the two lists and clearing the formatting; Link swaps it for a box taking the
    address (Remove takes a link off). Once per editor page, outside the panes the studio swaps.
--}}
@php
    $mod = __('Ctrl');
    $tools = [
        ['bold', 'bold', __('Bold'), $mod.'+B'],
        ['italic', 'italic', __('Italic'), $mod.'+I'],
        ['underline', 'underline', __('Underline'), $mod.'+U'],
        ['strikeThrough', 'strikethrough', __('Strikethrough'), $mod.'+Shift+X'],
        null,
        ['link', 'link', __('Link'), $mod.'+K'],
        null,
        ['insertUnorderedList', 'list-ul', __('Bulleted list'), null],
        ['insertOrderedList', 'list-ol', __('Numbered list'), null],
        null,
        ['removeFormat', 'text-slash', __('Clear formatting'), null],
    ];
@endphp
<div class="pc-rich-bar" role="toolbar" aria-label="{{ __('Formatting') }}" data-rich-bar hidden>
    <div class="flex items-center gap-0.5" data-rich-tools>
        @foreach ($tools as $tool)
            @if ($tool === null)
                <span class="pc-rich-sep" aria-hidden="true"></span>
            @else
                @php([$command, $icon, $label, $keys] = $tool)
                <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-rich-command="{{ $command }}" aria-label="{{ $label }}"
                    data-pc-tooltip="{{ $keys ? $label.' · '.$keys : $label }}" @if (! in_array($command, ['link', 'removeFormat'], true)) aria-pressed="false" @endif>
                    <i class="fa-regular fa-{{ $icon }}" aria-hidden="true"></i>
                </button>
            @endif
        @endforeach
    </div>
    <form class="flex items-center gap-1.5" data-rich-link hidden>
        <input type="url" class="pc-input pc-input-sm w-56" placeholder="https://example.org" aria-label="{{ __('Link address') }}" data-rich-url>
        <button type="submit" class="pc-btn pc-btn-primary pc-btn-sm">{{ __('Link') }}</button>
        <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-rich-unlink aria-label="{{ __('Remove link') }}" data-pc-tooltip="{{ __('Remove link') }}">
            <i class="fa-regular fa-link-slash" aria-hidden="true"></i>
        </button>
    </form>
</div>
