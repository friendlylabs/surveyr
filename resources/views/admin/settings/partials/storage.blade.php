{{-- Storage, in three forms saved on their own: Limits (partials/storage-limits), Private storage (where respondents' files are kept and that
     storage's details) and Public assets (partials/storage-assets). pages/admin-settings.js shows each storage's fields and runs its test. --}}
<div class="pc-settings-stack flex flex-col gap-10">
@include('admin.settings.partials.storage-limits')

<form method="POST" action="{{ route('admin.settings.storage') }}" onsubmit="submitForm(event)" novalidate class="pc-settings-panel" aria-labelledby="storageSettingsTitle" data-storage-form data-test-url="{{ route('admin.settings.storage.test') }}">
    <header class="pc-settings-head">
        <h2 id="storageSettingsTitle" class="pc-section-title">{{ __('Private storage') }}</h2>
        <p class="pc-section-desc">{{ __('Where files respondents upload are kept. They\'re never public: only people with access to a form see them, through this app.') }}</p>
    </header>
    <div class="pc-settings-body">
        <div class="flex max-w-160 flex-col gap-5">
            <div>
                {{-- the test sits beside the storage it checks, for the external ones only --}}
                <div class="flex items-end gap-2">
                    <div class="min-w-0 grow">
                        <x-form.select id="driver" name="driver" :label="__('Storage')" :options="collect($storages)->map(fn ($storage) => $storage[0])->all()" :selected="$driver" :search="false" data-storage-driver />
                    </div>
                    <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-storage-test data-storage-fields="s3 r2" @if ($driver === 'local') hidden @endif aria-label="{{ __('Test connection') }}" data-pc-tooltip="{{ __('Test connection') }}">
                        <i class="fa-regular fa-paper-plane" aria-hidden="true"></i>
                    </button>
                </div>
                @foreach ($storages as $key => [$name, $hint])
                    <p class="pc-field-hint" data-storage-hint="{{ $key }}" @if ($driver !== $key) hidden @endif>{{ $hint }}</p>
                @endforeach
            </div>

            {{-- secrets are never shown again: a placeholder says one is saved, and leaving it empty keeps it --}}
            <div class="flex flex-col gap-4" data-storage-fields="s3" @if ($driver !== 's3') hidden @endif>
                <x-form.input id="s3Key" name="s3_key" :label="__('Access key ID')" :value="$s3['key'] ?? ''" autocomplete="off" required />
                <x-form.input id="s3Secret" name="s3_secret" type="password" :label="__('Secret access key')" autocomplete="new-password"
                    :placeholder="$s3HasSecret ? __('Saved. Leave empty to keep it.') : ''" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input id="s3Bucket" name="s3_bucket" :label="__('Bucket')" :value="$s3['bucket'] ?? ''" autocomplete="off" required />
                    <x-form.input id="s3Region" name="s3_region" :label="__('Region')" :value="$s3['region'] ?? ''" autocomplete="off" placeholder="us-east-1" />
                </div>
                <x-form.input id="s3Endpoint" name="s3_endpoint" type="url" :label="__('Endpoint')" :value="$s3['endpoint'] ?? ''" autocomplete="off"
                    placeholder="https://s3.example.com" :hint="__('Only for S3-compatible stores other than Amazon S3. Empty: Amazon S3.')" />
                <label class="pc-check">
                    <input type="checkbox" name="s3_path_style" value="1" @checked($s3['path_style'] ?? false)>
                    {{ __('Path-style addresses (bucket in the path, as MinIO needs)') }}
                </label>
            </div>

            <div class="flex flex-col gap-4" data-storage-fields="r2" @if ($driver !== 'r2') hidden @endif>
                <x-form.input id="r2Account" name="r2_account" :label="__('Account ID')" :value="$r2['account'] ?? ''" autocomplete="off" required
                    :hint="__('In the Cloudflare dashboard, under R2: the ID in your account\'s S3 API address.')" />
                <x-form.input id="r2Key" name="r2_key" :label="__('Access key ID')" :value="$r2['key'] ?? ''" autocomplete="off" required />
                <x-form.input id="r2Secret" name="r2_secret" type="password" :label="__('Secret access key')" autocomplete="new-password"
                    :placeholder="$r2HasSecret ? __('Saved. Leave empty to keep it.') : ''" />
                <x-form.input id="r2Bucket" name="r2_bucket" :label="__('Bucket')" :value="$r2['bucket'] ?? ''" autocomplete="off" required />
            </div>

        </div>
    </div>
    <footer class="pc-settings-foot">
        <button type="submit" class="pc-btn pc-btn-primary" @disabled(config('surveyr.demo'))>{{ __('Save storage') }}</button>
    </footer>
</form>

@include('admin.settings.partials.storage-assets')
</div>
