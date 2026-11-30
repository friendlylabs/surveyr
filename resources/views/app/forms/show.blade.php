{{--
    A form's overview (FormOverviewController@show), the first screen when a form is opened: its description and
    actions, then tabs (the open one follows ?tab=): Overview and, for those who can edit it, Settings.
--}}
<x-layout-app :title="$form->title" :subtitle="$form->description">
    <x-slot:header>
        <div class="ms-auto flex items-center gap-2">
            <div class="pc-dropdown">
                <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-pc-trigger="dropdown" data-pc-target="#formMoreMenu" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('More actions') }}">
                    <i class="fa-regular fa-ellipsis" aria-hidden="true"></i>
                </button>
                <div id="formMoreMenu" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                    <button type="button" class="pc-dropdown-item" role="menuitem" data-pc-trigger="modal" data-pc-target="#shareForm">
                        <i class="fa-regular fa-share-nodes text-base" aria-hidden="true"></i>{{ __('Share') }}
                    </button>
                    <a href="{{ route('forms.preview', $form) }}" class="pc-dropdown-item" role="menuitem">
                        <i class="fa-regular fa-eye text-base" aria-hidden="true"></i>{{ __('Preview') }}
                    </a>
                    <a href="{{ route('public.forms.show', $form) }}" class="pc-dropdown-item" role="menuitem" target="_blank" rel="noopener">
                        <i class="fa-regular fa-arrow-up-right-from-square text-base" aria-hidden="true"></i>{{ __('Open form') }}
                    </a>
                </div>
            </div>
            {{-- a new saved view, made here (partials/overview/add-view) --}}
            <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-pc-trigger="offcanvas" data-pc-target="#addView" aria-label="{{ __('New view') }}" data-pc-tooltip="{{ __('New view') }}">
                <i class="fa-regular fa-filter" aria-hidden="true"></i>
            </button>
            @if ($canEdit)
                <a href="{{ route('forms.build', $form) }}" class="pc-btn pc-btn-primary">
                    <i class="fa-regular fa-pen" aria-hidden="true"></i><span class="pc-btn-label">{{ __('Edit form') }}</span>
                </a>
            @endif
        </div>
    </x-slot:header>

    @php
        // each tab: its name, and the line under it while it's open
        $tabs = ['overview' => [__('Overview'), __('Responses at a glance, and the ways into them.')]];
        if ($canEdit) {
            $tabs += ['settings' => [__('Settings'), __('What the form is called, when it\'s open, and what happens after a response.')]];
        }
    @endphp

    {{-- the panels' container holds the navigator too, so its title and line switch with the tab (pc-tabs.js) --}}
    <div id="formPanels" class="flex w-full flex-col pb-6">
        <div class="pc-form-nav">
            @foreach ($tabs as $value => [$label, $line])
                <div class="min-w-0" data-pc-tab-panel="{{ $value }}" data-pc-open="{{ $tab === $value ? 'true' : 'false' }}">
                    <h2 id="formNav-{{ $value }}" class="pc-section-title">{{ $label }}</h2>
                    <p class="pc-section-desc">{{ $line }}</p>
                </div>
            @endforeach
            {{-- with Overview alone, no switch --}}
            @if (count($tabs) > 1)
                <div data-pc-tabs-group data-pc-tabs-panels="#formPanels" data-pc-tabs-query="tab" class="pc-tabs pc-tabs-soft ms-auto flex-none" role="tablist" aria-label="{{ $form->title }}">
                    @foreach ($tabs as $value => [$label, $line])
                        <button type="button" data-pc-trigger="tabs" data-pc-value="{{ $value }}" id="formTab-{{ $value }}" @class(['pc-tab', 'pc-tab-active' => $tab === $value])
                            role="tab" aria-selected="{{ $tab === $value ? 'true' : 'false' }}" aria-controls="formPanel-{{ $value }}" @unless ($tab === $value) tabindex="-1" @endunless>{{ $label }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- the tabs' panels, sliding in and out as the tab changes (app.css .pc-form-panels) --}}
        <div class="pc-form-panels">
            <div id="formPanel-overview" class="pc-overview" data-pc-tab-panel="overview" data-pc-open="{{ $tab === 'overview' ? 'true' : 'false' }}" role="tabpanel" aria-labelledby="formNav-overview">
                @include('app.forms.partials.overview.chart')
                @if ($flagStats)
                    @include('app.forms.partials.overview.flags')
                @endif
                @include('app.forms.partials.overview.submissions')
            </div>
            @if ($canEdit)
                <div id="formPanel-settings" class="max-w-5xl" data-pc-tab-panel="settings" data-pc-open="{{ $tab === 'settings' ? 'true' : 'false' }}" role="tabpanel" aria-labelledby="formNav-settings">
                    <div class="pc-section-stack">
                        @include('app.forms.partials.settings.general')
                        @include('app.forms.partials.settings.access')
                        @include('app.forms.partials.settings.submission')
                    </div>
                </div>
            @endif
        </div>
    </div>

    @include('app.forms.partials.share')
    @include('app.forms.partials.overview.add-view')

    @push('body')
        <script src="@asset('assets/js/pc-tabs.js')" defer></script>
        @if ($canEdit)
            <script src="@asset('assets/js/pages/form-settings.js')" defer></script>
        @endif
        <script src="@asset('assets/js/pages/response-filters.js')" defer></script>
    @endpush
</x-layout-app>
