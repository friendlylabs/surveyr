{{--
    Integrations › Connectors (ConnectorsController@index), for the workspace's Owner and Admins: email digests and
    Google Sheets copies, each with the forms it follows, how it's doing and when it last ran. New connector offers each
    type (Google Sheets once Google is set up in Admin › Settings); Edit fills partials/update-connector.
--}}
<x-layout-app :title="__('Integrations')" :subtitle="__('Send responses on, to inboxes and spreadsheets.')">
    <x-slot:header>
        <div class="ms-auto flex items-center gap-2">
            @include('app.integrations.partials.nav', ['current' => 'connectors'])
            <div class="pc-dropdown">
                <button type="button" class="pc-btn pc-btn-primary" data-pc-trigger="dropdown" data-pc-target="#newConnectorMenu" aria-haspopup="menu" aria-expanded="false">
                    <i class="fa-regular fa-plus" aria-hidden="true"></i><span class="pc-btn-label">{{ __('New connector') }}</span>
                </button>
                <div id="newConnectorMenu" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                    <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-pc-trigger="offcanvas" data-pc-target="#addDigest">
                        <i class="fa-regular fa-envelope text-base" aria-hidden="true"></i>{{ __('Email digest') }}
                    </button>
                    @if ($googleReady)
                        <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-pc-trigger="offcanvas" data-pc-target="#addSheets">
                            <i class="fa-regular fa-table text-base" aria-hidden="true"></i>{{ __('Google Sheets') }}
                        </button>
                    @else
                        <span class="pc-dropdown-item w-full cursor-default text-pc-muted" role="menuitem" aria-disabled="true" data-pc-tooltip="{{ __('An install admin turns Google Sheets on under Admin › Settings › Connectors first.') }}">
                            <i class="fa-regular fa-table text-base" aria-hidden="true"></i>{{ __('Google Sheets') }}
                        </span>
                    @endif
                </div>
            </div>
        </div>
    </x-slot:header>

    <x-table :paginator="$connectors" :label="__('Connectors')" :filterable="false">
        <x-slot:head>
            <th>{{ __('Connector') }}</th>
            <th class="pc-col-more">{{ __('Forms') }}</th>
            <th class="pc-col-hide">{{ __('Goes to') }}</th>
            <th class="pc-col-more">{{ __('Last run') }}</th>
            <th class="w-12"><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        <x-slot:empty>
            <x-empty icon="arrows-split-up-and-left" :title="__('No connectors yet')">
                <div class="max-w-xs">{{ __('Email people a digest of new responses each day or week, or copy every response into a Google spreadsheet.') }}</div>
            </x-empty>
        </x-slot:empty>

        @foreach ($connectors as $connector)
            @php($digest = $connector->type === App\Models\Connector::DIGEST)
            @php($connected = ! $digest && $connector->setting('spreadsheet_id') && $connector->secrets)
            <tr>
                <td>
                    <span class="flex items-center gap-2">
                        <i class="fa-regular fa-{{ $digest ? 'envelope' : 'table' }} flex-none text-pc-muted" aria-hidden="true"></i>
                        <span class="truncate font-bold text-pc-ink">{{ $connector->name }}</span>
                    </span>
                    <span class="block truncate text-xs text-pc-muted">
                        @if ($digest)
                            {{ $connector->setting('frequency') === 'weekly'
                                ? __('Email digest, :day at :hour', ['day' => $weekdays[$connector->setting('weekday', 1)] ?? '', 'hour' => $hours[$connector->setting('hour', 8)] ?? ''])
                                : __('Email digest, every day at :hour', ['hour' => $hours[$connector->setting('hour', 8)] ?? '']) }}
                        @else
                            {{ __('Google Sheets') }}
                        @endif
                    </span>
                </td>
                <td class="pc-col-more text-[13px] text-pc-text-2">
                    {{ $connector->all_forms ? __('All forms') : trans_choice(':count form|:count forms', $connector->forms->count()) }}
                </td>
                <td class="pc-col-hide text-[13px] text-pc-text-2">
                    @if ($digest)
                        @php($names = collect($connector->setting('recipients', []))->map(fn ($id) => $memberNames[$id] ?? null)->filter())
                        <span class="block max-w-64 truncate" title="{{ $names->join(', ') }}">{{ $names->isEmpty() ? __('Nobody') : $names->join(', ') }}</span>
                    @elseif ($connected)
                        <a href="{{ $connector->setting('spreadsheet_url') }}" target="_blank" rel="noopener" class="pc-link">{{ __('Open spreadsheet') }}</a>
                        <span class="block truncate text-xs text-pc-muted">{{ $connector->setting('account') }}</span>
                    @else
                        <span class="text-pc-danger-ink">{{ __('Not connected') }}</span>
                    @endif
                </td>
                <td class="pc-col-more text-[13px]">
                    @if ($connector->error)
                        <span class="text-pc-danger-ink" title="{{ $connector->error }}">{{ __('Failed') }}</span>
                        <span class="block max-w-56 truncate text-xs text-pc-muted" title="{{ $connector->error }}">{{ $connector->error }}</span>
                    @else
                        <span class="whitespace-nowrap text-pc-text-2">{{ $connector->last_run_at?->diffForHumans() ?? __('Not yet') }}</span>
                    @endif
                </td>
                <td class="text-end">
                    <div class="pc-dropdown">
                        <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="dropdown" data-pc-target="#connectorMenu-{{ $connector->hash }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Actions for :name', ['name' => $connector->name]) }}">
                            <i class="fa-regular fa-ellipsis-vertical text-base" aria-hidden="true"></i>
                        </button>
                        <div id="connectorMenu-{{ $connector->hash }}" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                            {{-- the payload fills the type's shared edit panel (app.js data-pc-edit) --}}
                            @php($editPayload = ['action' => route('connectors.update', $connector), 'subtitle' => $connector->name, 'fields' => [
                                'name' => $connector->name, 'scope' => $connector->all_forms ? 'all' : 'chosen', 'forms' => $connector->forms->pluck('hash')->all(),
                            ] + ($digest ? [
                                'frequency' => $connector->setting('frequency', 'daily'), 'weekday' => (string) $connector->setting('weekday', 1), 'hour' => (string) $connector->setting('hour', 8),
                                'recipients' => collect($connector->setting('recipients', []))->map(fn ($id) => $memberHashes[$id] ?? null)->filter()->values()->all(),
                            ] : [])])
                            <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-pc-edit="#{{ $digest ? 'editDigest' : 'editSheets' }}" data-pc-payload="{{ json_encode($editPayload) }}">
                                <i class="fa-regular fa-pen text-base" aria-hidden="true"></i>{{ __('Edit') }}
                            </button>
                            @if ($digest)
                                <form method="POST" action="{{ route('connectors.send', $connector) }}" onsubmit="submitForm(event)">
                                    @csrf
                                    <button type="submit" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown">
                                        <i class="fa-regular fa-paper-plane text-base" aria-hidden="true"></i>{{ __('Send now') }}
                                    </button>
                                </form>
                            @elseif ($googleReady)
                                <a href="{{ route('connectors.google', $connector) }}" class="pc-dropdown-item w-full" role="menuitem">
                                    <i class="fa-regular fa-link text-base" aria-hidden="true"></i>{{ $connected ? __('Connect again') : __('Connect Google') }}
                                </a>
                            @endif
                            <div class="pc-dropdown-divider"></div>
                            <form method="POST" action="{{ route('connectors.destroy', $connector) }}" onsubmit="submitForm(event)">
                                @csrf
                                <button type="submit" class="pc-dropdown-item pc-dropdown-item-danger w-full" role="menuitem" data-pc-dismiss="dropdown"
                                    data-pc-confirm="{{ __('Remove :name?', ['name' => $connector->name]) }}"
                                    data-pc-confirm-text="{{ $digest ? __('Nobody gets this digest any more.') : __('New responses stop going to the spreadsheet. The spreadsheet stays in its Google account.') }}"
                                    data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Remove') }}">
                                    <i class="fa-regular fa-trash-can text-base" aria-hidden="true"></i>{{ __('Remove') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>

    @include('app.integrations.partials.add-connector')
    @include('app.integrations.partials.update-connector')

    @push('body')
        <script src="@asset('assets/js/pages/integrations.js')" defer></script>
    @endpush
</x-layout-app>
