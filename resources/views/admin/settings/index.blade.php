{{--
    The install's settings (Admin\SettingsController): a column of groups ($groups, with a search over their names and
    keywords) and the open group ($group, kept in ?group=) beside it, switched in place (pc-tabs.js). Each group is a
    form of its own, saved on its own (partials/*).
--}}
<x-layout-app :title="__('Settings')">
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

    @push('head')
        @vite('resources/js/admin/map-preview.js')
    @endpush
    @push('body')
        <script src="@asset('assets/js/pc-tabs.js')" defer></script>
        <script src="@asset('assets/js/pages/admin-settings.js')" defer></script>
    @endpush
</x-layout-app>
