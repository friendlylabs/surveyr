{{--
    The attach picker: every question the report's forms can chart, by form, found with the search box; picking one adds
    its chart to the section the picker was opened from (reports/index.js posts it, with the form's default visual), and
    "More options" opens the form's full chart panel (grouped charts, a title, a visual). $forms, $panels
--}}
<x-dialog.offcanvas id="attachPicker" :title="__('Attach chart')" :subtitle="__('Pick a question; its chart goes in the section')">
    <div class="pc-input-group">
        <i class="fa-regular fa-magnifying-glass" aria-hidden="true"></i>
        <input type="search" class="pc-input" placeholder="{{ __('Search questions across forms') }}" autocomplete="off" aria-label="{{ __('Search questions') }}" data-studio-pick-search>
    </div>

    @foreach ($forms as $formHash => $form)
        <div class="flex flex-col gap-1" data-studio-pick-group>
            <div class="pc-studio-group-head">
                <span class="pc-studio-kicker flex items-center gap-2"><span class="pc-studio-dot pc-studio-dot-{{ $panels[$formHash]['colour'] }}" aria-hidden="true"></span>{{ $form->title }}</span>
                <button type="button" class="pc-btn pc-btn-ghost pc-btn-sm" data-studio-pick-more="addChart-{{ $formHash }}">{{ __('More options') }}</button>
            </div>
            <ul class="pc-studio-list">
                @forelse ($panels[$formHash]['chartable'] as $name => $title)
                    <li data-studio-pick-item="{{ Str::lower($title.' '.$name) }}">
                        <button type="button" class="pc-studio-row" data-studio-pick data-form="{{ $formHash }}" data-question="{{ $name }}">
                            <i class="fa-regular fa-chart-simple text-pc-muted" aria-hidden="true"></i>
                            <span class="min-w-0 flex-1 truncate">{{ $title }}</span>
                            <i class="fa-regular fa-plus text-xs text-pc-muted" aria-hidden="true"></i>
                        </button>
                    </li>
                @empty
                    <li class="pc-studio-note">{{ __('No questions this form can chart.') }}</li>
                @endforelse
            </ul>
        </div>
    @endforeach
    <p class="pc-studio-note" data-studio-pick-none hidden>{{ __('No question matches.') }}</p>
</x-dialog.offcanvas>
