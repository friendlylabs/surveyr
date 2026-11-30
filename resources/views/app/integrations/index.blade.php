{{--
    Integrations (IntegrationsController@index), for the workspace's Owner and Admins: its API keys, each made for a
    system rather than a person, with its abilities, the forms it reaches, when it was last used and expires. New key and
    Rotate answer with the key once (partials/key-made, pages/integrations.js); Edit fills partials/update.
--}}
<x-layout-app :title="__('Integrations')" :subtitle="__('API keys for other systems.')">
    <x-slot:header>
        <div class="ms-auto flex items-center gap-2">
            @include('app.integrations.partials.nav', ['current' => 'keys'])
            <a href="{{ url('/docs/api') }}" class="pc-btn pc-btn-secondary pc-btn-icon" target="_blank" rel="noopener" aria-label="{{ __('API docs') }}" data-pc-tooltip="{{ __('API docs') }}">
                <i class="fa-regular fa-book" aria-hidden="true"></i>
            </a>
            <button type="button" class="pc-btn pc-btn-primary" data-pc-trigger="offcanvas" data-pc-target="#addIntegration">
                <i class="fa-regular fa-plus" aria-hidden="true"></i><span class="pc-btn-label">{{ __('New key') }}</span>
            </button>
        </div>
    </x-slot:header>

    <x-table :paginator="$integrations" :label="__('API keys')" :filterable="false">
        <x-slot:head>
            <th>{{ __('Key') }}</th>
            <th class="pc-col-hide">{{ __('Abilities') }}</th>
            <th class="pc-col-more">{{ __('Forms') }}</th>
            <th class="pc-col-more">{{ __('Last used') }}</th>
            <th class="pc-col-hide">{{ __('Expires') }}</th>
            <th class="w-12"><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        <x-slot:empty>
            <x-empty icon="code-merge" :title="__('No API keys yet')">
                <div class="max-w-xs">{{ __('An API key lets another system read your forms and responses, send responses in, or work with zones, without a person signing in.') }}</div>
            </x-empty>
        </x-slot:empty>

        @foreach ($integrations as $integration)
            @php($token = $integration->tokens->first())
            <tr>
                <td>
                    <span class="block truncate font-bold text-pc-ink">{{ $integration->name }}</span>
                    <span class="block truncate text-xs text-pc-muted">
                        {{ $integration->description ?: __('Made by :name, :time', ['name' => $integration->user?->name ?? __('someone who has left'), 'time' => $integration->created_at->diffForHumans()]) }}
                    </span>
                </td>
                <td class="pc-col-hide">
                    <div class="flex flex-wrap gap-1">
                        @foreach ($integration->abilities as $ability)
                            <span class="pc-badge pc-badge-neutral">{{ $abilities[$ability] ?? $ability }}</span>
                        @endforeach
                    </div>
                </td>
                <td class="pc-col-more text-[13px] text-pc-text-2">
                    {{ $integration->all_forms ? __('All forms') : trans_choice(':count form|:count forms', $integration->forms->count()) }}
                </td>
                <td class="pc-col-more whitespace-nowrap text-[13px] text-pc-text-2">{{ $token?->last_used_at?->diffForHumans() ?? __('Not used yet') }}</td>
                <td class="pc-col-hide whitespace-nowrap text-[13px]">
                    @if (! $token)
                        <span class="text-pc-danger-ink">{{ __('No key') }}</span>
                    @elseif (! $token->expires_at)
                        <span class="text-pc-text-2">{{ __('No expiry') }}</span>
                    @elseif ($token->expires_at->isPast())
                        <span class="text-pc-danger-ink">{{ __('Expired') }}</span>
                    @else
                        <span class="text-pc-text-2" title="{{ $token->expires_at->format('j M Y, H:i') }}">{{ $token->expires_at->format('j M Y') }}</span>
                    @endif
                </td>
                <td class="text-end">
                    <div class="pc-dropdown">
                        <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="dropdown" data-pc-target="#integrationMenu-{{ $integration->hash }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Actions for :name', ['name' => $integration->name]) }}">
                            <i class="fa-regular fa-ellipsis-vertical text-base" aria-hidden="true"></i>
                        </button>
                        <div id="integrationMenu-{{ $integration->hash }}" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                            {{-- the payload fills the shared edit modal (app.js data-pc-edit) --}}
                            @php($editPayload = ['action' => route('integrations.update', $integration), 'subtitle' => $integration->name, 'fields' => [
                                'name' => $integration->name, 'description' => $integration->description, 'abilities' => $integration->abilities,
                                'scope' => $integration->all_forms ? 'all' : 'chosen', 'forms' => $integration->forms->pluck('hash')->all(),
                            ]])
                            <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-pc-edit="#editIntegration" data-pc-payload="{{ json_encode($editPayload) }}">
                                <i class="fa-regular fa-pen text-base" aria-hidden="true"></i>{{ __('Edit') }}
                            </button>
                            <form method="POST" action="{{ route('integrations.rotate', $integration) }}" data-key-form>
                                @csrf
                                <button type="submit" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown"
                                    data-pc-confirm="{{ __('Replace this key?') }}" data-pc-confirm-text="{{ __('A new key is made and the old one stops working at once: update the system that uses it.') }}"
                                    data-pc-confirm-icon="warning" data-pc-confirm-button="{{ __('Replace key') }}">
                                    <i class="fa-regular fa-arrows-rotate text-base" aria-hidden="true"></i>{{ __('Rotate') }}
                                </button>
                            </form>
                            <div class="pc-dropdown-divider"></div>
                            <form method="POST" action="{{ route('integrations.destroy', $integration) }}" onsubmit="submitForm(event)">
                                @csrf
                                <button type="submit" class="pc-dropdown-item pc-dropdown-item-danger w-full" role="menuitem" data-pc-dismiss="dropdown"
                                    data-pc-confirm="{{ __('Revoke :name?', ['name' => $integration->name]) }}" data-pc-confirm-text="{{ __('Anything using this key stops working at once. This can\'t be undone.') }}"
                                    data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Revoke') }}">
                                    <i class="fa-regular fa-trash-can text-base" aria-hidden="true"></i>{{ __('Revoke') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>

    @include('app.integrations.partials.add')
    @include('app.integrations.partials.update')
    @include('app.integrations.partials.key-made')

    @push('body')
        <script src="@asset('assets/js/pages/integrations.js')" defer></script>
    @endpush
</x-layout-app>
