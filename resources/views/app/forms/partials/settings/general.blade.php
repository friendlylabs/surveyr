{{--
    General: title, description and the flag group (its flags under it); with manage, the spaces and collaborators
    (FormSettingsController@updateGeneral). Choosing another flag group clears the responses' flags, so the save asks
    first when it changes and some are flagged (pages/form-settings.js). $flagGroupOptions, $flaggedCount.
--}}
<form method="POST" action="{{ route('forms.settings.general', $form) }}" onsubmit="submitForm(event)" novalidate data-form-general>
    <x-section id="generalSettings" :title="__('General')" :description="__('What the form is called, and who works on it.')" split>
        <div class="flex max-w-160 flex-col gap-4">
            <x-form.input id="formTitle" name="title" :label="__('Title')" :value="$form->title" required autocomplete="off" />
            <x-form.textarea id="formDescription" name="description" :label="__('Description')" :value="$form->description" rows="3" />
            <div>
                <x-form.select id="formFlagGroup" name="flag_group" :label="__('Flag group')" :options="$flagGroupOptions" :selected="$form->flagGroup?->hash"
                    :placeholder="__('No flags')" :hint="__('Mark responses as they\'re reviewed. Groups are made on the Flags page.')"
                    data-flag-group="{{ $form->flagGroup?->hash }}" />
                @if ($form->flagGroup)
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($form->flagGroup->flags as $flag)
                            <x-flag :flag="$flag" />
                        @endforeach
                    </div>
                @endif
            </div>
            @if ($canManage)
                <x-form.select id="formCollaborators" name="collaborators" :label="__('Collaborators')" :options="$collaboratorOptions" multiple
                    :selected="$form->collaborators->pluck('hash')->all()" :placeholder="__('Only the owner')"
                    :hint="$form->owner ? __(':name owns this form. Collaborators can edit it wherever it sits.', ['name' => $form->owner->name]) : null" />
                <x-form.select id="formSpaces" name="spaces" :label="__('Spaces')" :options="$spaceOptions" multiple
                    :selected="$form->spaces->pluck('hash')->all()" :placeholder="__('Personal (no space)')"
                    :hint="__('People in these spaces work on the form through their role there.')" />
            @endif
            <div>
                <button type="submit" class="pc-btn pc-btn-primary"
                    @if ($flaggedCount)
                        data-flag-confirm="{{ __('Change the flag group?') }}"
                        data-flag-confirm-text="{{ trans_choice('If the group changes, the :count flagged response is unflagged.|If the group changes, the :count flagged responses are unflagged.', $flaggedCount) }}"
                    @endif>{{ __('Save changes') }}</button>
            </div>
        </div>
    </x-section>
</form>
