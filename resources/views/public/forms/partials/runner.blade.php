{{-- The open form, drawn and sent by pages/public-form.js --}}
@push('head')
    <x-surveyjs entry="form" />
@endpush

{{-- the form's languages, when it's translated into any (pages/public-form.js fills and shows it) --}}
<label class="pc-public-language" data-form-language hidden>
    <i class="fa-regular fa-globe" aria-hidden="true"></i>
    <span class="sr-only">{{ __('Language') }}</span>
    <select data-form-language-select></select>
</label>

<main id="publicForm" class="pc-public-form"></main>

{{-- read by pages/public-form.js; the hex flags keep a "</script>" typed into the form from closing this tag --}}
<script type="application/json" id="publicFormConfig">{!! json_encode([
    'content' => $form->content ?: (object) [],
    'theme' => $form->theme ?: (object) [],
    'submitUrl' => route('public.forms.submit', $form),
    'uploadUrl' => route('public.forms.upload', $form),
    'locale' => app()->getLocale(),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>

@push('body')
    {{-- the app's date and time picker, which date and time answers are drawn in (resources/js/surveyjs/date.js) --}}
    <script src="@asset('assets/js/pc-date.js')" defer></script>
    <script src="@asset('assets/js/pages/public-form.js')" defer></script>
@endpush
