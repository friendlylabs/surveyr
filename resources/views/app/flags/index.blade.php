{{-- Flags (FlagGroupsController@index): the workspace's flag groups, each a set of flags a form marks its responses with --}}
<x-layout-app :title="__('Flags')">
    <x-slot:header>
        <div class="ms-auto flex items-center gap-2">
            <button type="button" class="pc-btn pc-btn-primary" data-pc-trigger="offcanvas" data-pc-target="#addFlagGroup">
                <i class="fa-regular fa-plus" aria-hidden="true"></i><span class="pc-btn-label">{{ __('New flag group') }}</span>
            </button>
        </div>
    </x-slot:header>

    <x-table :paginator="$groups" :label="__('Flag groups')" :filterable="$hasGroups">
        <x-slot:search>
            <x-search :placeholder="__('Search flag groups')" />
        </x-slot:search>

        <x-slot:head>
            <th>{{ __('Group') }}</th>
            <th class="pc-col-hide">{{ __('Flags') }}</th>
            <th class="pc-col-more">{{ __('Forms') }}</th>
            <th class="pc-col-hide">{{ __('Started by') }}</th>
            <th class="pc-col-hide">{{ __('Dates') }}</th>
            <th class="w-12"><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        <x-slot:empty>
            @if (request()->filled('q'))
                <x-empty icon="magnifying-glass" :title="__('No flag groups match')">
                    <div class="max-w-xs">{{ __('Try another search.') }}</div>
                </x-empty>
            @else
                <x-empty icon="bookmark" :title="__('No flag groups yet')">
                    <div class="max-w-xs">{{ __('A flag group is a set of flags, such as Verified or Needs follow-up, that a form marks its responses with as they\'re reviewed.') }}</div>
                </x-empty>
            @endif
        </x-slot:empty>

        @foreach ($groups as $group)
            <tr>
                <td>
                    <span class="block truncate font-bold text-pc-ink">{{ $group->name }}</span>
                    @if ($group->description)<span class="block truncate text-xs text-pc-muted">{{ $group->description }}</span>@endif
                    {{-- on a phone the flags sit here, under the name, in place of their column --}}
                    <div class="mt-1.5 flex flex-wrap gap-1 sm:hidden">
                        @foreach ($group->flags as $flag)
                            <x-flag :flag="$flag" />
                        @endforeach
                    </div>
                </td>
                <td class="pc-col-hide">
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($group->flags as $flag)
                            <x-flag :flag="$flag" />
                        @endforeach
                    </div>
                </td>
                <td class="pc-col-more text-[13px] text-pc-text-2">{{ trans_choice(':count form|:count forms', $group->forms_count) }}</td>
                <td class="pc-col-hide text-[13px] text-pc-text-2">{{ $group->user?->name ?? '—' }}</td>
                {{-- when it was made, and under it when it last changed --}}
                <td class="pc-col-hide whitespace-nowrap">
                    <span class="block font-mono text-xs text-pc-text-2" title="{{ __('Created') }}">{{ $group->created_at->format('j M Y') }}</span>
                    <span class="block text-xs text-pc-muted" title="{{ $group->updated_at->format('j M Y, H:i') }}">{{ __('Updated :time', ['time' => $group->updated_at->diffForHumans()]) }}</span>
                </td>
                <td class="text-end">
                    @canany(['update', 'delete'], $group)
                        <div class="pc-dropdown">
                            <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="dropdown" data-pc-target="#flagGroupMenu-{{ $group->hash }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Actions for :name', ['name' => $group->name]) }}">
                                <i class="fa-regular fa-ellipsis-vertical text-base" aria-hidden="true"></i>
                            </button>
                            <div id="flagGroupMenu-{{ $group->hash }}" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                                @can('update', $group)
                                    {{-- the payload fills the shared edit panel (pages/flags.js) --}}
                                    @php($editPayload = ['action' => route('flags.update', $group), 'subtitle' => $group->name, 'fields' => ['name' => $group->name, 'description' => $group->description, 'flags' => $group->flags]])
                                    <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-flag-edit="editFlagGroup" data-flag-payload="{{ json_encode($editPayload) }}">
                                        <i class="fa-regular fa-pen text-base" aria-hidden="true"></i>{{ __('Edit') }}
                                    </button>
                                @endcan
                                @can('delete', $group)
                                    <div class="pc-dropdown-divider"></div>
                                    <form method="POST" action="{{ route('flags.destroy', $group) }}" onsubmit="submitForm(event)">
                                        <button type="submit" class="pc-dropdown-item pc-dropdown-item-danger w-full" role="menuitem" data-pc-dismiss="dropdown"
                                            data-pc-confirm="{{ __('Delete :name?', ['name' => $group->name]) }}"
                                            data-pc-confirm-text="{{ $group->forms_count ? trans_choice('The :count form using it is left without flags, and its responses unflagged.|The :count forms using it are left without flags, and their responses unflagged.', $group->forms_count) : __('No form uses it.') }}"
                                            data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Delete') }}">
                                            <i class="fa-regular fa-trash-can text-base" aria-hidden="true"></i>{{ __('Delete') }}
                                        </button>
                                    </form>
                                @endcan
                            </div>
                        </div>
                    @endcanany
                </td>
            </tr>
        @endforeach
    </x-table>

    @include('app.flags.partials.add-group')
    @include('app.flags.partials.update-group')

    @push('body')
        <script src="@asset('assets/js/pages/flags.js')" defer></script>
    @endpush
</x-layout-app>
