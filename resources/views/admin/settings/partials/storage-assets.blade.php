{{-- Public assets: where images used in forms are kept (AssetStorage), public by nature: the storage, its keys (the upload storage's, or
     its own: data-asset-keys shows only when "the same keys" is off), its bucket and public address, and a test that uploads a file and
     fetches it back without signing (pages/admin-settings.js) --}}
<form method="POST" action="{{ route('admin.settings.assets') }}" onsubmit="submitForm(event)" novalidate class="pc-settings-panel" aria-labelledby="assetSettingsTitle" data-storage-form data-test-url="{{ route('admin.settings.assets.test') }}">
    <header class="pc-settings-head">
        <h2 id="assetSettingsTitle" class="pc-section-title">{{ __('Public assets') }}</h2>
        <p class="pc-section-desc">{{ __('Where images used in forms are kept: logos, backgrounds, pictures in questions. Anyone with a form\'s link sees them, so they\'re served from a public address. Forms refer to them through this app, so switching storage never breaks one.') }}</p>
    </header>
    <div class="pc-settings-body">
        <div class="flex max-w-160 flex-col gap-5">
            <div>
                {{-- the test (upload, then fetch it back unsigned) sits beside the storage it checks, for the external ones only --}}
                <div class="flex items-end gap-2">
                    <div class="min-w-0 grow">
                        <x-form.select id="assetDriver" name="asset_driver" :label="__('Storage')" :options="collect($assetStorages)->map(fn ($storage) => $storage[0])->all()" :selected="$assetDriver" :search="false" data-storage-driver />
                    </div>
                    <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-storage-test data-storage-fields="s3 r2" @if ($assetDriver === 'local') hidden @endif aria-label="{{ __('Test connection') }}" data-pc-tooltip="{{ __('Test connection') }}">
                        <i class="fa-regular fa-paper-plane" aria-hidden="true"></i>
                    </button>
                </div>
                @foreach ($assetStorages as $key => [$name, $hint])
                    <p class="pc-field-hint" data-storage-hint="{{ $key }}" @if ($assetDriver !== $key) hidden @endif>{{ $hint }}</p>
                @endforeach
            </div>

            {{-- offered only when Private storage is the same kind (its keys can then be shared); otherwise this storage takes its own --}}
            @php($sharesKeys = $assetSameKeys && $assetDriver === $driver)
            <div class="flex flex-col gap-4" data-storage-fields="{{ in_array($driver, ['s3', 'r2'], true) ? $driver : 'none' }}" @if ($assetDriver !== $driver || $driver === 'local') hidden @endif>
                <label class="pc-check">
                    <input type="checkbox" name="asset_same_keys" value="1" @checked($assetSameKeys) data-asset-same-keys>
                    {{ __('Use the same keys as Private storage') }}
                </label>
            </div>

            {{-- its own keys: secrets are never shown again, and leaving one empty keeps it --}}
            <div class="flex flex-col gap-4" data-storage-fields="s3" @if ($assetDriver !== 's3') hidden @endif>
                <div class="flex flex-col gap-4" data-asset-keys @if ($sharesKeys) hidden @endif>
                    <x-form.input id="assetS3Key" name="asset_s3_key" :label="__('Access key ID')" :value="$assetS3['key'] ?? ''" autocomplete="off" required />
                    <x-form.input id="assetS3Secret" name="asset_s3_secret" type="password" :label="__('Secret access key')" autocomplete="new-password"
                        :placeholder="$assetS3HasSecret ? __('Saved. Leave empty to keep it.') : ''" />
                    <x-form.input id="assetS3Endpoint" name="asset_s3_endpoint" type="url" :label="__('Endpoint')" :value="$assetS3['endpoint'] ?? ''" autocomplete="off"
                        placeholder="https://s3.example.com" :hint="__('Only for S3-compatible stores other than Amazon S3. Empty: Amazon S3.')" />
                    <label class="pc-check">
                        <input type="checkbox" name="asset_s3_path_style" value="1" @checked($assetS3['path_style'] ?? false)>
                        {{ __('Path-style addresses (bucket in the path, as MinIO needs)') }}
                    </label>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input id="assetS3Bucket" name="asset_s3_bucket" :label="__('Bucket')" :value="$assetS3['bucket'] ?? ''" autocomplete="off" required
                        :hint="__('A bucket of its own, readable by anyone, not the private storage bucket.')" />
                    <x-form.input id="assetS3Region" name="asset_s3_region" :label="__('Region')" :value="$assetS3['region'] ?? ''" autocomplete="off" placeholder="us-east-1" />
                </div>
            </div>

            <div class="flex flex-col gap-4" data-storage-fields="r2" @if ($assetDriver !== 'r2') hidden @endif>
                <div class="flex flex-col gap-4" data-asset-keys @if ($sharesKeys) hidden @endif>
                    <x-form.input id="assetR2Account" name="asset_r2_account" :label="__('Account ID')" :value="$assetR2['account'] ?? ''" autocomplete="off" required
                        :hint="__('In the Cloudflare dashboard, under R2: the ID in your account\'s S3 API address.')" />
                    <x-form.input id="assetR2Key" name="asset_r2_key" :label="__('Access key ID')" :value="$assetR2['key'] ?? ''" autocomplete="off" required />
                    <x-form.input id="assetR2Secret" name="asset_r2_secret" type="password" :label="__('Secret access key')" autocomplete="new-password"
                        :placeholder="$assetR2HasSecret ? __('Saved. Leave empty to keep it.') : ''" />
                </div>
                <x-form.input id="assetR2Bucket" name="asset_r2_bucket" :label="__('Bucket')" :value="$assetR2['bucket'] ?? ''" autocomplete="off" required
                    :hint="__('A bucket of its own with public access on, not the private storage bucket.')" />
            </div>

            <div data-storage-fields="s3 r2" @if ($assetDriver === 'local') hidden @endif>
                <x-form.input id="assetUrl" name="asset_url" type="url" :label="__('Public address')" :value="$assetUrl ?? ''" autocomplete="off" required
                    placeholder="https://assets.example.org" :hint="__('Where the bucket\'s files are read from: its r2.dev address or custom domain (R2), its bucket address or a CloudFront domain (S3).')" />
            </div>
        </div>
    </div>
    <footer class="pc-settings-foot">
        <button type="submit" class="pc-btn pc-btn-primary" @disabled(config('surveyr.demo'))>{{ __('Save storage') }}</button>
    </footer>
</form>
