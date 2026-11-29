{{--
    A response's flag menu: its badge as the button, the form's flags and Clear in the menu, each posting to
    FormResponsesController@flag in place (pages/responses.js swaps the badge). Used by each row and by the side panel
    (whose response and badge pages/responses.js sets). $menuId, $hash (the response, or '' for the panel), $flag (its
    flag), $flagGroup, $up (the menu opens upward, at the panel's foot).
--}}
<div class="pc-dropdown" data-flag-menu>
    <button type="button" class="pc-flag-trigger" data-pc-trigger="dropdown" data-pc-target="#{{ $menuId }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Flag') }}">
        <span data-flag-badge>@if ($hash !== '')<x-flag :flag="$flag" />@endif</span><i class="fa-regular fa-chevron-down text-[10px] text-pc-muted" aria-hidden="true"></i>
    </button>
    <div id="{{ $menuId }}" @class(['pc-dropdown-menu', 'pc-dropdown-menu-up pc-dropdown-menu-end' => $up ?? false]) role="menu" aria-hidden="true">
        @foreach ($flagGroup->flags as $option)
            <form method="POST" action="{{ route('forms.responses.flag', $form) }}" data-flag-set>
                <input type="hidden" name="responses[]" value="{{ $hash }}">
                <input type="hidden" name="flag" value="{{ $option['key'] }}">
                <button type="submit" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown">
                    <span class="pc-dot pc-dot-sm" style="background-color: {{ $option['color'] }}" aria-hidden="true"></span>{{ $option['label'] }}
                </button>
            </form>
        @endforeach
        <div class="pc-dropdown-divider"></div>
        <form method="POST" action="{{ route('forms.responses.flag', $form) }}" data-flag-set>
            <input type="hidden" name="responses[]" value="{{ $hash }}">
            <input type="hidden" name="flag" value="">
            <button type="submit" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown">
                <i class="fa-regular fa-xmark text-base" aria-hidden="true"></i>{{ __('Clear flag') }}
            </button>
        </form>
    </div>
</div>
