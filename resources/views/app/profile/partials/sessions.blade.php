{{--
    Sessions: the browsers signed in to this account (each browser at one address, however many sign-ins it holds), this
    device first, then the phones and tablets the Collect app is signed in on (AppDevicesController; the sidebar's QR
    button signs in one more). Log a browser out, this browser's older sessions, or every other browser; sign a device
    out (pages/profile.js).
--}}
<x-section id="sessions" :title="__('Sessions')" :description="__('The browsers and Collect app devices signed in to your account. If you don\'t recognise one, sign it out and change your password.')" split>
    @if ($sessions->sum('others') > 0)
        <x-slot:actions>
            <button type="button" class="pc-btn pc-btn-soft-danger pc-btn-sm" data-session-action="others" @disabled(config('surveyr.demo'))>{{ __('Log out other browsers') }}</button>
        </x-slot:actions>
    @endif
    <ul class="pc-section-list">
        @if (! $sessionsListed)
            <li class="pc-section-row text-[13px] text-pc-muted">{{ __('Browsers are listed when sessions are kept in the database (SESSION_DRIVER=database).') }}</li>
        @endif
        @foreach ($sessions as $session)
            <li class="pc-section-row" data-session-row>
                <span class="relative flex-none">
                    <span class="pc-empty-icon mb-0 size-9"><i class="fa-regular fa-{{ $session->mobile ? 'mobile-screen' : 'desktop' }} text-lg" aria-hidden="true"></i></span>
                    {{-- this device: a green dot on the icon's bottom-left --}}
                    @if ($session->current)
                        <span class="pc-dot pc-dot-sm pc-dot-success absolute bottom-0 start-0 box-content size-2 border-2 border-pc-sheet" data-pc-tooltip="{{ __('This device') }}"></span>
                    @endif
                </span>
                <div class="min-w-0 flex-1">
                    <div class="text-[13px] font-medium">
                        {{ $session->device }}
                        @if ($session->current)<span class="sr-only">{{ __('(this device)') }}</span>@endif
                    </div>
                    <div class="font-pc-mono text-[11px] text-pc-muted">
                        {{ $session->ip_address ?? __('Unknown IP') }} · {{ $session->current ? __('Active now') : __('Last active :time', ['time' => $session->last_active->diffForHumans()]) }}
                        @if ($session->current && $session->others)
                            · {{ trans_choice(':count older session|:count older sessions', $session->others, ['count' => $session->others]) }}
                        @elseif ($session->sessions > 1)
                            · {{ trans_choice(':count session|:count sessions', $session->sessions, ['count' => $session->sessions]) }}
                        @endif
                    </div>
                </div>
                @if (! $session->current)
                    <button type="button" class="pc-btn pc-btn-secondary pc-btn-sm" data-session-action="logout" @disabled(config('surveyr.demo')) data-session-device="{{ $session->key }}">{{ __('Log out') }}</button>
                @elseif ($session->others)
                    <button type="button" class="pc-btn pc-btn-secondary pc-btn-sm" data-session-action="older" @disabled(config('surveyr.demo')) data-session-device="{{ $session->key }}">{{ __('End older') }}</button>
                @endif
            </li>
        @endforeach
        @foreach ($devices as $device)
            <li class="pc-section-row" data-device-row>
                <span class="pc-empty-icon mb-0 size-9 flex-none"><i class="fa-regular fa-mobile-screen-button text-lg" aria-hidden="true"></i></span>
                <div class="min-w-0 flex-1">
                    <div class="truncate text-[13px] font-medium">{{ $device->name }} <span class="pc-badge pc-badge-neutral ms-1">{{ __('Collect app') }}</span></div>
                    <div class="font-pc-mono text-[11px] text-pc-muted">
                        {{ __('Signed in :time', ['time' => $device->created_at->diffForHumans()]) }}
                        · {{ $device->last_used_at ? __('last used :time', ['time' => $device->last_used_at->diffForHumans()]) : __('not used yet') }}
                    </div>
                </div>
                <button type="button" class="pc-btn pc-btn-secondary pc-btn-sm" data-device-action="sign-out" data-device-id="{{ $device->hash }}">{{ __('Sign out') }}</button>
            </li>
        @endforeach
    </ul>
</x-section>
