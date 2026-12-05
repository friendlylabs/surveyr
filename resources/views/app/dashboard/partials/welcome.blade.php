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
            {!! __(':name is an open-source software that leverages proprietary :components for its form-building capability. Regardless of the use case, you are required to obtain a developer license from SurveyJS to use the component in the platform. For more information on licensing, please refer to the :licensing and the :eula.', [
                'name' => e(config('app.name')),
                'components' => '<a href="https://surveyjs.io/survey-creator/documentation/overview" rel="nofollow noopener" target="_blank">'.e(__('SurveyJS components')).'</a>',
                'licensing' => '<a href="https://surveyjs.io/licensing" rel="nofollow noopener" target="_blank">'.e(__('SurveyJS licensing page')).'</a>',
                'eula' => '<a href="https://surveyjs.io/Developer-License-Agreement.pdf" rel="nofollow noopener" target="_blank">'.e(__('EULA')).'</a>',
            ]) !!}
        </p>
    </div>
</section>
