{{--
    The install's settings (Admin\SettingsController): a column of groups ($groups, with a search over their names and
    keywords) and the open group ($group, kept in ?group=) beside it, switched in place (pc-tabs.js). Each group is a
    form of its own, saved on its own (partials/*).
--}}
<x-layout-app :title="__('Settings')">
    {{-- on a narrow screen the groups are behind this button, in a sheet from the bottom (#settingsGroups) --}}
    <x-slot:header>
        <div class="ms-auto flex items-center gap-2 md:hidden">
            <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-pc-trigger="offcanvas" data-pc-target="#settingsGroups" aria-label="{{ __('Settings groups') }}" data-pc-tooltip="{{ __('Settings groups') }}">
                <i class="fa-regular fa-gear" aria-hidden="true"></i>
            </button>
        </div>
    </x-slot:header>

    <div class="pc-settings">
        <nav class="pc-settings-nav" aria-label="{{ __('Settings') }}">
            <div class="pc-settings-search">
                <div class="pc-input-group w-full" role="search">
                    <i class="fa-regular fa-magnifying-glass text-base" aria-hidden="true"></i>
                    <input class="pc-input" type="search" placeholder="{{ __('Search settings') }}" aria-label="{{ __('Search settings') }}" autocomplete="off" data-settings-search>
                </div>
            </div>
            <div data-pc-tabs-group data-pc-tabs-panels="#settingsPanels" data-pc-tabs-query="group" role="tablist" aria-orientation="vertical" class="pc-settings-list">
                @foreach ($groups as $key => [$label, $icon, $keywords])
                    <button type="button" data-pc-trigger="tabs" data-pc-value="{{ $key }}" @class(['pc-tab', 'pc-tab-active' => $group === $key]) role="tab"
                        aria-selected="{{ $group === $key ? 'true' : 'false' }}" aria-controls="settingsPanel-{{ $key }}" @unless ($group === $key) tabindex="-1" @endunless
                        data-settings-item="{{ mb_strtolower($label.' '.$keywords) }}">
                        <i class="fa-regular fa-{{ $icon }}" aria-hidden="true"></i>{{ $label }}
                    </button>
                @endforeach
                <p class="pc-settings-none" data-settings-none hidden>{{ __('No settings match.') }}</p>
            </div>
        </nav>

        <div id="settingsPanels" class="pc-settings-content">
            @foreach (array_keys($groups) as $key)
                <div id="settingsPanel-{{ $key }}" data-pc-tab-panel="{{ $key }}" data-pc-open="{{ $group === $key ? 'true' : 'false' }}" role="tabpanel">
                    @include('admin.settings.partials.'.$key)
                </div>
            @endforeach
        </div>
    </div>

    {{-- a demo install (SURVEYR_DEMO): pinned to the foot of the page, below however long the open group runs --}}
    @if (config('surveyr.demo'))
        <div class="sticky bottom-0 mt-auto bg-pc-sheet pt-6">
            <div class="pc-alert pc-alert-warning" role="status">{{ __('This is a demo: settings can be looked at but not saved.') }}</div>
        </div>
    @endif

    {{-- the groups on a narrow screen: the same search and list; picking one opens it (the side list's tab) and closes the sheet --}}
    <x-dialog.offcanvas id="settingsGroups" :title="__('Settings')" class="pc-offcanvas-bottom" :footer="false">
        <div class="pc-input-group w-full" role="search">
            <i class="fa-regular fa-magnifying-glass text-base" aria-hidden="true"></i>
            <input class="pc-input" type="search" placeholder="{{ __('Search settings') }}" aria-label="{{ __('Search settings') }}" autocomplete="off" data-settings-search>
        </div>
        <div class="pc-settings-list">
            @foreach ($groups as $key => [$label, $icon, $keywords])
                <button type="button" @class(['pc-tab', 'pc-tab-active' => $group === $key]) data-settings-pick="{{ $key }}" data-settings-item="{{ mb_strtolower($label.' '.$keywords) }}">
                    <i class="fa-regular fa-{{ $icon }}" aria-hidden="true"></i>{{ $label }}
                </button>
            @endforeach
            <p class="pc-settings-none" data-settings-none hidden>{{ __('No settings match.') }}</p>
        </div>
    </x-dialog.offcanvas>

    @push('head')
        @vite('resources/js/admin/map-preview.js')
    @endpush
    @push('body')
        <script src="@asset('assets/js/pc-tabs.js')" defer></script>
        <script src="@asset('assets/js/pc-toggle.js')" defer></script>
        <script src="@asset('assets/js/pages/admin-settings.js')" defer></script>
    @endpush
</x-layout-app>
