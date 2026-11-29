{{--
    The dashboard (DashboardController): counts, responses over time, a welcome and the most active forms, over what the
    user can see. Without forms, the first steps instead.
--}}
<x-layout-app :title="__('Dashboard')">
    <div class="pc-dash flex w-full flex-col gap-5 pb-6">
        @if ($hasForms)
            @include('app.dashboard.partials.counts')
            <div class="pc-dash-split">
                @include('app.dashboard.partials.chart')
                @include('app.dashboard.partials.welcome')
            </div>
            @include('app.dashboard.partials.active-forms')
        @else
            <div class="pc-dash-split">
                @include('app.dashboard.partials.start')
                @include('app.dashboard.partials.welcome')
            </div>
        @endif
    </div>
</x-layout-app>
