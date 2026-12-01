{{--
    Copilot (CopilotSettings): the AI model the install's Copilot features use, any service that speaks the OpenAI
    chat-completions format, and which features are on. Saving asks the model for a one-word answer first; the test
    button does only that (Admin\SettingsController@updateCopilot, @testCopilot).
--}}
<form method="POST" action="{{ route('admin.settings.copilot') }}" onsubmit="submitForm(event)" novalidate class="pc-settings-panel" aria-labelledby="copilotSettingsTitle"
    data-copilot-form data-test-url="{{ route('admin.settings.copilot.test') }}">
    <header class="pc-settings-head">
        <h2 id="copilotSettingsTitle" class="pc-section-title">{{ __('Copilot') }}</h2>
        <p class="pc-section-desc">{{ __('The AI model behind Copilot. Any service that speaks the OpenAI chat-completions format works: OpenAI, a compatible provider, or a model you run yourself.') }}</p>
    </header>
    <div class="pc-settings-body">
        <div class="flex max-w-160 flex-col gap-5">
            <div class="flex flex-col gap-1.5">
                <h3 class="m-0 text-sm font-semibold text-pc-ink">{{ __('Model') }}</h3>
                <p class="m-0 text-[13px] text-pc-text-2">{{ __('Leave the model empty to turn Copilot off.') }}</p>
            </div>
            <x-form.input id="copilotUrl" name="copilot_url" type="url" :label="__('Address')" :value="$copilotUrl" autocomplete="off"
                placeholder="https://api.openai.com/v1" :hint="__('The service\'s API address, up to /v1. Requests go to its /chat/completions.')" />
            {{-- the test sits beside the model it checks --}}
            <div class="flex items-end gap-2">
                <div class="min-w-0 grow">
                    <x-form.input id="copilotModel" name="copilot_model" :label="__('Model')" :value="$copilotModel ?? ''" autocomplete="off" placeholder="gpt-4.1-mini" />
                </div>
                <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-copilot-test aria-label="{{ __('Test the model') }}" data-pc-tooltip="{{ __('Test the model') }}">
                    <i class="fa-regular fa-paper-plane" aria-hidden="true"></i>
                </button>
            </div>
            {{-- the key is never shown again: a placeholder says one is saved, and leaving it empty keeps it --}}
            <x-form.input id="copilotKey" name="copilot_key" type="password" :label="__('API key')" autocomplete="new-password"
                :placeholder="$copilotHasKey ? __('Saved. Leave empty to keep it.') : ''" :hint="__('Optional for services that take none, such as a model on your own server.')" />

            <div class="flex flex-col gap-1.5">
                <h3 class="m-0 text-sm font-semibold text-pc-ink">{{ __('Features') }}</h3>
                <p class="m-0 text-[13px] text-pc-text-2">{{ __('What Copilot does in the app.') }}</p>
            </div>
            {{-- each feature: what it does, its switch at the end (pc-toggle.js keeps the hidden checkbox in step) --}}
            @php($creatorOn = in_array('creator', $copilotFeatures, true))
            <div class="flex items-center gap-4">
                <div class="flex min-w-0 grow flex-col gap-0.5">
                    <span id="copilotCreatorLabel" class="text-sm text-pc-ink">{{ __('Creator assistant') }}</span>
                    <span class="text-[13px] text-pc-text-2">{{ __('A chat in the form builder that builds and edits forms from plain instructions.') }}</span>
                </div>
                <button type="button" role="switch" class="pc-toggle" data-pc-trigger="toggle" data-pc-target="#copilotCreator" data-pc-on="{{ $creatorOn ? 'true' : 'false' }}"
                    aria-checked="{{ $creatorOn ? 'true' : 'false' }}" aria-labelledby="copilotCreatorLabel">
                    <span class="pc-toggle-thumb"></span>
                </button>
                <input type="checkbox" id="copilotCreator" name="copilot_features[]" value="creator" hidden data-pc-toggle-input @checked($creatorOn)>
            </div>
        </div>
    </div>
    <footer class="pc-settings-foot">
        <button type="submit" class="pc-btn pc-btn-primary" @disabled(config('surveyr.demo'))>{{ __('Save Copilot') }}</button>
    </footer>
</form>
