{{--
    The access code step (Public\FormsController@unlock): the right code opens the form for the browser session. It
    looks like the form it opens: the form's background image behind it (dimmed), its logo, title and description.
--}}
@php
    $logo = $form->content['logo'] ?? null;
    $description = $form->content['description'] ?? null;
    $background = $form->theme['backgroundImage'] ?? null;
@endphp

<main class="pc-public-notice pc-unlock" @if ($background) style="--pc-unlock-image: url('{{ $background }}')" @endif>
    <div class="pc-unlock-card">
        <div class="pc-unlock-head">
            @if ($logo)
                <img src="{{ $logo }}" alt="" class="pc-unlock-logo">
            @else
                <span class="pc-empty-icon"><i class="fa-regular fa-key text-[22px]" aria-hidden="true"></i></span>
            @endif
            <h1 class="pc-unlock-title">{{ $form->title }}</h1>
            @if (is_string($description) && $description !== '')
                <p class="pc-unlock-description">{{ $description }}</p>
            @endif
        </div>

        <form method="POST" action="{{ route('public.forms.unlock', $form) }}" class="pc-unlock-form">
            @csrf
            <div>
                <label class="pc-label" for="accessCode">{{ __('Access code') }}</label>
                <span class="pc-input-group">
                    <i class="fa-regular fa-key" aria-hidden="true"></i>
                    <input id="accessCode" name="access_code" type="password" class="pc-input pe-16" autocomplete="off" required autofocus data-pc-pw-input
                        placeholder="{{ __('Enter the code') }}" @error('access_code') aria-invalid="true" @enderror aria-describedby="accessCodeError">
                    <button type="button" class="pc-input-addon" data-pc-pw-toggle aria-label="{{ __('Show code') }}">{{ __('SHOW') }}</button>
                </span>
                @error('access_code')<div id="accessCodeError" class="pc-field-error">{{ $message }}</div>@enderror
            </div>
            <button type="submit" class="pc-btn pc-btn-primary pc-btn-lg w-full">{{ __('Open form') }}<i class="fa-regular fa-arrow-right" aria-hidden="true"></i></button>
        </form>

        <p class="pc-unlock-help">{{ __("Don't have a code? Ask the person who sent you this form.") }}</p>
    </div>
</main>

@push('body')
    <script src="@asset('assets/js/pc-password.js')" defer></script>
@endpush
