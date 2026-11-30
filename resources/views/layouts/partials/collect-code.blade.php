{{-- A QR code that signs the Collect app in, working once for a few minutes: opened from the sidebar's QR button on any page (pages/account.js fills it and counts down) --}}
<x-dialog.modal id="deviceCode" :title="__('Connect a device')" :subtitle="__('In the Collect app, choose Scan to sign in and point the camera at this code.')">
    <div class="flex flex-col items-center gap-3">
        <div class="rounded-pc border border-pc-border-soft bg-white p-3 [&_svg]:block [&_svg]:size-48" data-device-qr></div>
        <p class="m-0 font-pc-mono text-xs text-pc-muted" data-device-expiry aria-live="polite"></p>
    </div>
    <x-slot:footer>
        <button type="button" class="pc-btn pc-btn-secondary" data-device-action="renew" hidden>{{ __('New code') }}</button>
        <button type="button" class="pc-btn pc-btn-primary ms-auto" data-pc-dismiss="modal">{{ __('Done') }}</button>
    </x-slot:footer>
</x-dialog.modal>
