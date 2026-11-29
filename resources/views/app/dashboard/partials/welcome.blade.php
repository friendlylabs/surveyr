{{-- The welcome card: what the app does, the Collect app and the SurveyJS licence note, over soft circles (app.css) --}}
<section class="pc-card pc-dash-welcome" aria-labelledby="dashWelcomeTitle">
    <div class="pc-card-body relative flex h-full flex-col gap-3 text-sm text-pc-text-2">
        <h2 id="dashWelcomeTitle" class="pc-section-title mb-1">{{ __('Welcome to :name', ['name' => config('app.name')]) }}</h2>
        <p class="m-0">{{ __('Build forms, organise them into spaces, keep working data in zones and turn what you collect into shareable reports, no code needed.') }}</p>
        <p class="m-0">
            {!! __('Collect offline with :app and sync when you are back online.', ['app' => '<strong class="text-pc-ink">'.e(__(':name Collect', ['name' => config('app.name')])).'</strong>']) !!}
            <a href="https://play.google.com/store/apps/details?id=co.surveyr.collect" class="font-semibold" target="_blank" rel="noopener">{{ __('Get it on Google Play') }}</a>
        </p>
        <p class="m-0 mt-auto pt-3 text-xs text-pc-muted">
            {{ __(':name is open source and builds on proprietary SurveyJS components; using it requires a SurveyJS developer license.', ['name' => config('app.name')]) }}
            {!! __('See the :licensing and :eula.', [
                'licensing' => '<a href="https://surveyjs.io/licensing" rel="nofollow noopener" target="_blank">'.e(__('licensing page')).'</a>',
                'eula' => '<a href="https://surveyjs.io/Developer-License-Agreement.pdf" rel="nofollow noopener" target="_blank">'.e(__('EULA')).'</a>',
            ]) !!}
        </p>
    </div>
</section>
