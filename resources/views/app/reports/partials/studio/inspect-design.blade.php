{{--
    The inspector's Design block (the rail's Design row): the report's PDF design (App\Support\Reports\Look), saved as
    it's picked (resources/js/reports/design.js, not submitForm): previews of the cover and a section page, the accent
    (round swatches of the form builder's palettes, painted by design.js from the shared list, the last a custom
    colour), whether the pattern's faint corner shows on the other pages, and the generative cover pattern (each tile
    this report's own variation) with Shuffle for another. In a wider inspector (app.css). $report
--}}
@php
    $look = App\Support\Reports\Look::of($report);
    $palettes = ['surveyr' => __('Surveyr'), 'crimson' => __('Crimson'), 'ember' => __('Ember'), 'saffron' => __('Saffron'), 'lagoon' => __('Lagoon'), 'ocean' => __('Ocean'), 'violet' => __('Violet'), 'berry' => __('Berry'), 'slate' => __('Slate')];
    // no pattern first, as Blank
    $patterns = ['none' => __('Blank'), 'contours' => __('Contours'), 'flow' => __('Flow'), 'tiles' => __('Tiles'), 'circles' => __('Circles'), 'blocks' => __('Blocks'), 'halftone' => __('Halftone'), 'strata' => __('Strata'), 'rings' => __('Rings'), 'mosaic' => __('Mosaic'), 'constellation' => __('Constellation')];
@endphp
<div class="pc-studio-inspect" data-studio-inspect="design" hidden>
    <div>
        <span class="pc-studio-kicker">{{ __('PDF design') }}</span>
        <p class="pc-studio-note mt-1">{{ __('Used when the report is downloaded as a PDF. Changes save as you pick them.') }}</p>
    </div>

    <form method="POST" action="{{ route('reports.look', $report) }}" class="flex flex-col gap-5" data-report-look novalidate>
        <div class="pc-look-previews" aria-hidden="true">
            <figure class="m-0"><div class="pc-look-thumb" data-look-preview="cover"></div><figcaption>{{ __('Cover') }}</figcaption></figure>
            <figure class="m-0"><div class="pc-look-thumb" data-look-preview="page"></div><figcaption>{{ __('Section page') }}</figcaption></figure>
        </div>

        <fieldset class="m-0 border-0 p-0">
            <legend class="pc-label">{{ __('Accent') }}</legend>
            <div class="pc-look-swatches">
                @foreach ($palettes as $key => $label)
                    <label class="pc-look-swatch" data-pc-tooltip="{{ $label }}">
                        <input type="radio" name="palette" value="{{ $key }}" class="sr-only" @checked($look['palette'] === $key) aria-label="{{ $label }}">
                        <span data-look-swatch="{{ $key }}"></span>
                    </label>
                @endforeach
                {{-- the custom colour: the last circle, its picker laid over it (picking a colour picks it) --}}
                <label class="pc-look-swatch pc-look-custom" data-pc-tooltip="{{ __('Custom colour') }}">
                    <input type="radio" name="palette" value="custom" class="sr-only" @checked($look['palette'] === 'custom') aria-label="{{ __('Custom colour') }}">
                    <span data-look-swatch="custom"><i class="fa-regular fa-eye-dropper" aria-hidden="true"></i></span>
                    <input type="color" name="color" value="{{ $look['color'] ?? '#19b394' }}" aria-label="{{ __('Pick a custom colour') }}" data-look-colour>
                </label>
            </div>
            <p class="pc-studio-note mt-2" data-look-accent-name>{{ $palettes[$look['palette']] ?? __('Custom colour') }}</p>
        </fieldset>

        <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <span id="lookPagesLabel" class="block text-[13px] font-semibold text-pc-ink">{{ __('Show the pattern on every page') }}</span>
                <p class="pc-studio-note">{{ __('A faint corner of it on the contents and section pages.') }}</p>
            </div>
            <button type="button" role="switch" class="pc-toggle mt-0.5" data-pc-trigger="toggle" data-pc-target="#lookPages" data-pc-on="{{ $look['pages'] ? 'true' : 'false' }}" aria-checked="{{ $look['pages'] ? 'true' : 'false' }}" aria-labelledby="lookPagesLabel">
                <span class="pc-toggle-thumb"></span>
            </button>
            <input type="checkbox" id="lookPages" name="pages" value="1" hidden data-pc-toggle-input @checked($look['pages'])>
        </div>

        <fieldset class="m-0 border-0 p-0">
            <div class="mb-1.5 flex items-center justify-between gap-2">
                <legend class="pc-label m-0">{{ __('Cover pattern') }}</legend>
                <button type="button" class="pc-btn pc-btn-ghost pc-btn-sm" data-look-shuffle>
                    <i class="fa-regular fa-shuffle" aria-hidden="true"></i>{{ __('Shuffle') }}
                </button>
            </div>
            <div class="pc-look-patterns">
                @foreach ($patterns as $key => $label)
                    <label class="pc-look-pattern">
                        <input type="radio" name="pattern" value="{{ $key }}" class="sr-only" @checked($look['pattern'] === $key)>
                        <span class="pc-look-tile" data-look-tile="{{ $key }}" aria-hidden="true"></span>
                        <span class="truncate">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            <input type="hidden" name="seed" value="{{ $look['seed'] }}" data-look-seed>
        </fieldset>
    </form>
</div>
