{{--
    The zone's settings (ZonesController@update), in a modal: its name and description, and for its owner and the
    workspace's managers ($canManage) whether the public link is on, naming the forms that read it ($usage), with the
    link to copy.
--}}
<x-dialog.modal id="updateZone" :title="__('Zone settings')" :subtitle="$zone->name" :action="route('zones.update', $zone)">
    <x-form.input id="updateZoneName" name="name" maxlength="100" autocomplete="off" required :label="__('Name')" :value="$zone->name" />
    <x-form.textarea id="updateZoneDescription" name="description" maxlength="500" rows="3" :label="__('Description')" :value="$zone->description" />

    @if ($canManage)
        <div>
            <input type="hidden" name="has_public_link" value="1">
            <label class="pc-check"><input type="checkbox" name="is_public" value="1" @checked($zone->is_public)> {{ __('Public link on') }}</label>
            <div class="pc-field-hint">{{ __('Forms and the mobile app read the zone\'s sheets through this link, without signing in. Turned off, they lose these choices.') }}</div>
            @php($readers = collect($usage)->pluck('form')->unique()->values())
            @if ($readers->isNotEmpty())
                <div class="pc-field-hint text-pc-warning-text">
                    <i class="fa-regular fa-triangle-exclamation" aria-hidden="true"></i>
                    {{ trans_choice('Read now by :count form: :forms.|Read now by :count forms: :forms.', $readers->count(), ['forms' => $readers->take(5)->join(', ').($readers->count() > 5 ? ', …' : '')]) }}
                </div>
            @endif
        </div>
    @endif

    <div>
        <label class="pc-label" for="updateZoneLink">{{ __('Public link') }}</label>
        <div class="flex gap-2">
            <input id="updateZoneLink" type="text" class="pc-input pc-mono" value="{{ $zone->publicUrl() }}" readonly onfocus="this.select()">
            <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon flex-none" onclick="copyToClipboard(document.getElementById('updateZoneLink'))" aria-label="{{ __('Copy link') }}" data-pc-tooltip="{{ __('Copy link') }}">
                <i class="fa-regular fa-copy" aria-hidden="true"></i>
            </button>
        </div>
        <div class="pc-field-hint">{{ __('Add ?sheet= and a sheet\'s name for one sheet\'s rows only, as forms do.') }}</div>
    </div>
</x-dialog.modal>
