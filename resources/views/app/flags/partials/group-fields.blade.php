{{--
    A flag group's fields, shared by the add and edit panels ($prefix keeps their ids apart): its name and description,
    then its flags (with $flagsHint under their label, when given), a row each (colour, label; the key kept hidden so an
    edited flag keeps its responses), added from the line under them and removed by their button, as Visualize's rules
    are (app.css .pc-filter-*). pages/flags.js runs the rows.
--}}
<x-form.input :id="$prefix.'Name'" name="name" maxlength="50" autocomplete="off" required :label="__('Name')" :placeholder="__('e.g. Field review')" data-pc-autofocus />
<x-form.input :id="$prefix.'Description'" name="description" maxlength="300" autocomplete="off" :label="__('Description')" />

<div class="flex flex-col gap-1.5">
    <div>
        <span class="pc-label required">{{ __('Flags') }}</span>
        @isset($flagsHint)<p class="pc-field-hint m-0">{{ $flagsHint }}</p>@endisset
    </div>
    <div class="pc-filter-section">
        <div class="pc-filter-rules" data-flag-rows></div>
        <button type="button" class="pc-filter-insert" data-flag-add>
            <span><i class="fa-regular fa-plus" aria-hidden="true"></i>{{ __('Add flag') }}</span>
        </button>
    </div>
    <div id="{{ $prefix }}FlagsError" class="pc-field-error" data-flag-error hidden></div>
    <template data-flag-row>
        <div class="pc-filter-rule pc-flag-row" data-flag-item>
            <input type="hidden" data-flag-key>
            <input type="color" class="pc-flag-color" value="#19b394" aria-label="{{ __('Colour') }}" data-flag-color>
            <input type="text" class="pc-input" maxlength="{{ App\Models\FlagGroup::LABEL_MAX }}" autocomplete="off" placeholder="{{ __('e.g. Verified') }}" aria-label="{{ __('Label') }}" data-flag-label>
            <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-flag-remove aria-label="{{ __('Remove flag') }}">
                <i class="fa-regular fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
    </template>
</div>
