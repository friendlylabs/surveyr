{{--
    Floating side panel (pc-offcanvas.js), for record details and edits that shouldn't take the reader off the page:
    inset from the screen edges, with expand (wider panel) and close at the top right above a large title.
    Same contract as <x-dialog.modal>: with `action` the panel is a form posted by submitForm().
    Slots: default = body, `footer` replaces the Close / submit buttons (:footer="false" leaves the footer out). size = lg for the
    wider panel; class pc-offcanvas-start (from the left) or pc-offcanvas-bottom (a sheet from the bottom).
--}}
@props(['id', 'title', 'subtitle' => null, 'size' => null, 'action' => null, 'submit' => __('Save'), 'footer' => null])

@php($panelTag = $action ? 'form' : 'div')

<div id="{{ $id }}" {{ $attributes->class(['pc-offcanvas', "pc-offcanvas-$size" => $size]) }} role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="{{ $id }}Title">
    <div class="pc-offcanvas-backdrop" data-pc-dismiss="offcanvas"></div>
    <{{ $panelTag }} class="pc-offcanvas-panel" @if ($action) method="POST" action="{{ $action }}" onsubmit="submitForm(event)" novalidate @endif>
        @if ($action) @csrf @endif
        <div class="pc-offcanvas-header">
            <div class="pc-offcanvas-tools">
                <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm pc-offcanvas-expand max-sm:hidden" data-pc-offcanvas-expand aria-pressed="false" aria-label="{{ __('Expand panel') }}">
                    <i class="fa-regular fa-up-right-and-down-left-from-center pc-offcanvas-expand-icon text-base" aria-hidden="true"></i>
                    <i class="fa-regular fa-down-left-and-up-right-to-center pc-offcanvas-shrink-icon text-base" aria-hidden="true"></i>
                </button>
                <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-dismiss="offcanvas" aria-label="{{ __('Close') }}">
                    <i class="fa-regular fa-xmark text-base" aria-hidden="true"></i>
                </button>
            </div>
            <div id="{{ $id }}Title" class="pc-offcanvas-title" data-title>{{ $title }}</div>
            @if ($subtitle !== null)<div class="pc-offcanvas-subtitle" data-subtitle>{{ $subtitle }}</div>@endif
        </div>
        <div class="pc-offcanvas-body flex flex-col gap-5">
            {{ $slot }}
        </div>
        {{-- :footer="false": no footer at all (the header's close is enough, as in a sheet of choices) --}}
        @if ($footer !== false)
            <div class="pc-offcanvas-footer">
                @if ($footer)
                    {{ $footer }}
                @else
                    <button type="button" class="pc-btn pc-btn-secondary" data-pc-dismiss="offcanvas">{{ __('Close') }}</button>
                    @if ($action)<button type="submit" class="pc-btn pc-btn-primary">{{ $submit }}</button>@endif
                @endif
            </div>
        @endif
    </{{ $panelTag }}>
</div>
