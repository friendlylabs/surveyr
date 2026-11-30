{{-- Integrations' two pages, API keys and Connectors, as a soft chip in the page head ($current: keys or connectors) --}}
<nav class="pc-tabs pc-tabs-soft flex-none" aria-label="{{ __('Integrations') }}">
    <a href="{{ route('integrations') }}" @class(['pc-tab', 'pc-tab-active' => $current === 'keys']) @if ($current === 'keys') aria-current="page" @endif>{{ __('API keys') }}</a>
    <a href="{{ route('connectors') }}" @class(['pc-tab', 'pc-tab-active' => $current === 'connectors']) @if ($current === 'connectors') aria-current="page" @endif>{{ __('Connectors') }}</a>
</nav>
