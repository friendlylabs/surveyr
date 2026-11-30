{{--
    Loads one SurveyJS bundle (resources/js/surveyjs/{entry}.js) with the licence key from config/surveyr.php, which
    the bundle registers before rendering. Put it in the page's head stack; page scripts then use window.surveyjs.
      @push('head') <x-surveyjs entry="creator" /> @endpush
    entry: form (respondent view) | creator (form builder). Response charts are in-house (resources/js/visualize/index.js).
    It also carries the install's maps (MapSettings::client), which location questions and Visualize's maps read.
--}}
@props(['entry' => 'form'])

@php
    $entries = ['form', 'creator'];

    if (! in_array($entry, $entries, true)) {
        throw new InvalidArgumentException("Unknown SurveyJS entry [{$entry}]; use one of: ".implode(', ', $entries).'.');
    }
@endphp

{{-- the install's maps (Admin › Settings › Maps), for location questions' maps (resources/js/maps/tiles.js) --}}
<meta name="surveyr-maps" content="{{ json_encode(App\Support\MapSettings::client()) }}">
{{-- what respondents may upload (Admin › Settings › Storage › Limits), for file questions' pickers (resources/js/surveyjs/uploads.js) --}}
<meta name="surveyr-uploads" content="{{ json_encode(App\Support\UploadLimits::client()) }}">
@if (filled(config('surveyr.surveyjs.license_key')))
    <meta name="surveyjs-license" content="{{ config('surveyr.surveyjs.license_key') }}">
@endif
@vite("resources/js/surveyjs/{$entry}.js")
