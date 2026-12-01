{{-- The Storage group's opening: what the group holds, then the limits (UploadLimits): the largest file a respondent sends, the kinds
     of file they may send (groups, plus the install's own extensions; those that could run are never allowed), and the largest image
     in a form. A file question can narrow these for itself, never widen them. --}}
<form method="POST" action="{{ route('admin.settings.limits') }}" onsubmit="submitForm(event)" novalidate class="pc-settings-panel" aria-labelledby="limitSettingsTitle">
    <header class="pc-settings-head">
        <h2 id="limitSettingsTitle" class="pc-section-title">{{ __('Storage') }}</h2>
        <p class="pc-section-desc">{{ __('Choose how large and what kinds of files respondents can upload, and where uploaded files and the images used in forms are kept.') }}</p>
    </header>
    <div class="pc-settings-body">
        <div class="flex max-w-160 flex-col gap-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input id="limitMaxMb" name="max_mb" type="number" min="0.1" step="0.1" :label="__('Largest file (MB)')" :value="$maxMb" required
                    :hint="__('For each file a respondent uploads.')" />
                <x-form.input id="limitAssetMaxMb" name="asset_max_mb" type="number" min="0.1" step="0.1" :label="__('Largest image in a form (MB)')" :value="$assetMaxMb" required
                    :hint="__('For logos, backgrounds and pictures added in the builder.')" />
            </div>

            <fieldset class="flex flex-col gap-2">
                <legend class="pc-label">{{ __('Kinds of file respondents can upload') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($fileGroups as $key => [$label, $extensions])
                        <label class="pc-check items-start">
                            <input type="checkbox" name="groups[]" value="{{ $key }}" @checked(in_array($key, $chosenGroups, true))>
                            <span>{{ $label }} <span class="block text-xs text-pc-muted">{{ implode(', ', $extensions) }}</span></span>
                        </label>
                    @endforeach
                </div>
                <p class="pc-field-hint">{{ __('Signatures (png) and recordings (webm, ogg, m4a) are always accepted. Files that could run in a browser or on a computer (exe, html, svg, js…) never are.') }}</p>
            </fieldset>

            <x-form.input id="limitExtensions" name="extensions" :label="__('Other extensions')" :value="$extraExtensions" autocomplete="off" placeholder="kml, gpx, dwg"
                :hint="__('Separated by commas.')" />
        </div>
    </div>
    <footer class="pc-settings-foot">
        <button type="submit" class="pc-btn pc-btn-primary" @disabled(config('surveyr.demo'))>{{ __('Save limits') }}</button>
    </footer>
</form>
