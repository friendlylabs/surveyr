{{-- A key just made or rotated, shown once with a copy button (pages/integrations.js fills it); closing reloads the list --}}
<x-dialog.modal id="keyMade" :title="__('Copy the API key')" :subtitle="__('It won\'t be shown again. Store it in the system that uses it, or a password manager.')">
    <span class="pc-input-group">
        <input id="keyMadeValue" type="text" class="pc-input pe-16 font-pc-mono text-xs" readonly aria-label="{{ __('API key') }}">
        <button type="button" class="pc-input-addon" data-key-copy>{{ __('COPY') }}</button>
    </span>
    <p class="m-0 text-xs text-pc-muted">{{ __('Send it as a header: Authorization: Bearer <key>.') }}</p>
    <x-slot:footer>
        <button type="button" class="pc-btn pc-btn-primary ms-auto" data-pc-dismiss="modal">{{ __('Done') }}</button>
    </x-slot:footer>
</x-dialog.modal>
