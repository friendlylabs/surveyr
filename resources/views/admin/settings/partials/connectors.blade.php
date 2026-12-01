{{--
    Connectors: the services admins can send responses to from Integrations › Connectors. Email digests need only the
    install's mail; Google Sheets needs the install's own Google app (Admin\SettingsController@updateGoogle).
--}}
<form method="POST" action="{{ route('admin.settings.google') }}" onsubmit="submitForm(event)" novalidate class="pc-settings-panel" aria-labelledby="connectorSettingsTitle">
    <header class="pc-settings-head">
        <h2 id="connectorSettingsTitle" class="pc-section-title">{{ __('Connectors') }}</h2>
        <p class="pc-section-desc">{{ __('The services admins can send responses on to, under Integrations › Connectors. Email digests go out with the install\'s mail and need nothing here.') }}</p>
    </header>
    <div class="pc-settings-body">
        <div class="flex max-w-160 flex-col gap-5">
            <div class="flex flex-col gap-1.5">
                <h3 class="m-0 text-sm font-semibold text-pc-ink">{{ __('Google Sheets') }}</h3>
                <p class="m-0 text-[13px] text-pc-text-2">{{ __('Copies each response into a Google spreadsheet, through your own Google OAuth client.') }}</p>
            </div>
            <div class="flex flex-col gap-1.5">
                <label class="pc-label" for="googleRedirect">{{ __('Authorised redirect URI') }}</label>
                <span class="pc-input-group">
                    <input id="googleRedirect" type="text" class="pc-input pe-16 font-pc-mono text-xs" value="{{ $googleRedirect }}" readonly>
                    <button type="button" class="pc-input-addon" onclick="copyToClipboard(document.getElementById('googleRedirect'))">{{ __('COPY') }}</button>
                </span>            </div>
            <x-form.input id="googleClientId" name="google_client_id" :label="__('Client ID')" :value="$googleClientId ?? ''" autocomplete="off"
                placeholder="1234567890-abc.apps.googleusercontent.com" :hint="__('Leave it empty to turn Google Sheets off.')" />
            {{-- the secret is never shown again: a placeholder says one is saved, and leaving it empty keeps it --}}
            <x-form.input id="googleClientSecret" name="google_client_secret" type="password" :label="__('Client secret')" autocomplete="new-password"
                :placeholder="$googleHasSecret ? __('Saved. Leave empty to keep it.') : ''" />
        </div>
    </div>
    <footer class="pc-settings-foot">
        <button type="submit" class="pc-btn pc-btn-primary" @disabled(config('surveyr.demo'))>{{ __('Save Google Sheets') }}</button>
    </footer>
</form>
