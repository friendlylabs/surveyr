{{-- Notifications (MailSettings): how the install sends email, an SMTP server or not at all; saving a server sends the admin a test email first --}}
<form method="POST" action="{{ route('admin.settings.mail') }}" onsubmit="submitForm(event)" novalidate class="pc-settings-panel" aria-labelledby="notificationSettingsTitle"
    data-mail-form data-test-url="{{ route('admin.settings.mail.test') }}">
    <header class="pc-settings-head">
        <h2 id="notificationSettingsTitle" class="pc-section-title">{{ __('Notifications') }}</h2>
        <p class="pc-section-desc">{{ __('How the app sends email: sign-in links, password resets, exports and digests.') }}</p>
    </header>
    <div class="pc-settings-body">
        <div class="flex max-w-160 flex-col gap-5">
            {{-- the test sits beside the choice it checks, for an SMTP server only --}}
            <div class="flex items-end gap-2">
                <div class="min-w-0 grow">
                    <x-form.select id="mailDriver" name="mail_driver" :label="__('Send email')" :options="['smtp' => __('Through an SMTP server'), 'log' => __('Don\'t send (write it to the log)')]"
                        :selected="$mailDriver" :search="false" data-mail-driver />
                </div>
                <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-mail-test data-mail-fields @if ($mailDriver !== 'smtp') hidden @endif
                    aria-label="{{ __('Send test email') }}" data-pc-tooltip="{{ __('Send test email') }}">
                    <i class="fa-regular fa-paper-plane" aria-hidden="true"></i>
                </button>
            </div>

            <div class="flex flex-col gap-4" data-mail-fields @if ($mailDriver !== 'smtp') hidden @endif>
                <div class="grid gap-4 sm:grid-cols-12">
                    <div class="sm:col-span-6">
                        <x-form.input id="mailHost" name="mail_host" :label="__('Server')" :value="$mailDetails['host'] ?? ''" autocomplete="off" required placeholder="smtp.example.org" />
                    </div>
                    <div class="sm:col-span-3">
                        <x-form.input id="mailPort" name="mail_port" type="number" min="1" max="65535" :label="__('Port')" :value="$mailDetails['port'] ?? 587" required />
                    </div>
                    <div class="sm:col-span-3">
                        <x-form.select id="mailEncryption" name="mail_encryption" :label="__('Security')" :options="['tls' => 'STARTTLS', 'ssl' => 'SSL/TLS', 'none' => __('None')]"
                            :selected="$mailDetails['encryption'] ?? 'tls'" :search="false" />
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input id="mailUsername" name="mail_username" :label="__('Username')" :value="$mailDetails['username'] ?? ''" autocomplete="off" />
                    {{-- the password is never shown again: a placeholder says one is saved, and leaving it empty keeps it --}}
                    <x-form.input id="mailPassword" name="mail_password" type="password" :label="__('Password')" autocomplete="new-password"
                        :placeholder="$mailHasPassword ? __('Saved. Leave empty to keep it.') : ''" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input id="mailFromAddress" name="mail_from_address" type="email" :label="__('From address')" :value="$mailDetails['from_address'] ?? ''" autocomplete="off" required
                    placeholder="surveys@example.org" />
                <x-form.input id="mailFromName" name="mail_from_name" :label="__('From name')" :value="$mailDetails['from_name'] ?? ''" autocomplete="off" />
            </div>
        </div>
    </div>
    <footer class="pc-settings-foot">
        <button type="submit" class="pc-btn pc-btn-primary" @disabled(config('surveyr.demo'))>{{ __('Save') }}</button>
    </footer>
</form>
