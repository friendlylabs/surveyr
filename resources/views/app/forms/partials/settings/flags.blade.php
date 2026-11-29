{{--
    Flags: the flag group the form's responses are flagged from (FormSettingsController@updateFlags), its flags shown
    under the choice. Switching to another group (or none) clears the responses' flags, so the save asks first when some
    are flagged. $flagGroupOptions, $flaggedCount (FormSettingsController::sectionData).
--}}
<form method="POST" action="{{ route('forms.settings.flags', $form) }}" onsubmit="submitForm(event)" novalidate>
    <x-section id="flagSettings" :title="__('Flags')" :description="__('Mark responses as they\'re reviewed, with a flag group\'s flags.')" split>
        <div class="flex max-w-100 flex-col gap-4">
            <x-form.select id="formFlagGroup" name="flag_group" :label="__('Flag group')" :options="$flagGroupOptions" :selected="$form->flagGroup?->hash"
                :placeholder="__('No flags')" :hint="__('Groups are made on the Flags page.')" />
            @if ($form->flagGroup)
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($form->flagGroup->flags as $flag)
                        <x-flag :flag="$flag" />
                    @endforeach
                </div>
            @endif
            <div>
                <button type="submit" class="pc-btn pc-btn-primary"
                    @if ($flaggedCount)
                        data-pc-confirm="{{ __('Change the flag group?') }}"
                        data-pc-confirm-text="{{ trans_choice('If the group changes, the :count flagged response is unflagged.|If the group changes, the :count flagged responses are unflagged.', $flaggedCount) }}"
                        data-pc-confirm-icon="warning" data-pc-confirm-button="{{ __('Save') }}"
                    @endif>{{ __('Save changes') }}</button>
            </div>
        </div>
    </x-section>
</form>
