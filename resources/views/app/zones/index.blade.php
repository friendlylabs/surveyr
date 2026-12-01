{{-- Zones (ZonesController@index): the workspace's shared data sheets, which forms pull choices from by their link --}}
<x-layout-app :title="__('Zones')">
    <x-slot:header>
        <div class="ms-auto flex items-center gap-2">
            <button type="button" class="pc-btn pc-btn-primary" data-pc-trigger="modal" data-pc-target="#addZone">
                <i class="fa-regular fa-plus" aria-hidden="true"></i><span class="pc-btn-label">{{ __('New zone') }}</span>
            </button>
        </div>
    </x-slot:header>

    <x-table :paginator="$zones" :label="__('Zones')" :filterable="$hasZones">
        <x-slot:search>
            <x-search :placeholder="__('Search zones')" />
        </x-slot:search>

        <x-slot:head>
            <th>{{ __('Zone') }}</th>
            <th class="pc-col-more">{{ __('Data') }}</th>
            <th class="pc-col-hide">{{ __('Owner') }}</th>
            <th class="pc-col-hide">{{ __('Dates') }}</th>
            <th class="w-24"><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        <x-slot:empty>
            @if (request()->filled('q'))
                <x-empty icon="magnifying-glass" :title="__('No zones match')">
                    <div class="max-w-xs">{{ __('Try another search.') }}</div>
                </x-empty>
            @else
                <x-empty icon="server" :title="__('No zones yet')">
                    <div class="max-w-xs">{{ __('A zone is a set of data sheets, such as a list of schools or regions, that forms use for dynamic choices.') }}</div>
                </x-empty>
            @endif
        </x-slot:empty>

        @foreach ($zones as $zone)
            <tr>
                <td>
                    <a href="{{ route('zones.show', $zone) }}" class="block truncate font-bold text-pc-ink">{{ $zone->name }}</a>
                    @if ($zone->description)<span class="block truncate text-xs text-pc-muted">{{ $zone->description }}</span>@endif
                </td>
                <td class="pc-col-more text-[13px] text-pc-text-2">
                    <span class="block">{{ trans_choice(':count sheet|:count sheets', $zone->sheets_count) }}</span>
                    <span class="block text-xs text-pc-muted">
                        {{ trans_choice(':count row|:count rows', $zone->rows_count) }}@if ($zone->forms_count) · {{ trans_choice('used by :count form|used by :count forms', $zone->forms_count) }}@endif
                    </span>
                </td>
                <td class="pc-col-hide">
                    <div class="flex items-center gap-2">
                        @if ($zone->user)<x-avatar :user="$zone->user" size="sm" />@endif
                        {{-- the owner, and under the name how many others can edit --}}
                        <div class="min-w-0">
                            <span class="block whitespace-nowrap text-[13px] text-pc-text-2">{{ $zone->user?->name ?? '—' }}</span>
                            @if ($zone->editors->isNotEmpty())
                                <span class="block text-xs text-pc-muted">{{ trans_choice('+:count other|+:count others', $zone->editors->count()) }}</span>
                            @endif
                        </div>
                    </div>
                </td>
                {{-- when it was made, and under it when it last changed --}}
                <td class="pc-col-hide whitespace-nowrap">
                    <span class="block font-mono text-xs text-pc-text-2" title="{{ __('Created') }}">{{ $zone->created_at->format('j M Y') }}</span>
                    <span class="block text-xs text-pc-muted" title="{{ $zone->updated_at->format('j M Y, H:i') }}">{{ __('Updated :time', ['time' => $zone->updated_at->diffForHumans()]) }}</span>
                </td>
                <td class="text-end">
                    <div class="flex items-center justify-end gap-1">
                        @if ($zone->is_public)
                            <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" onclick="copyToClipboard(@js($zone->publicUrl()))" aria-label="{{ __('Copy public link of :name', ['name' => $zone->name]) }}" data-pc-tooltip="{{ __('Copy public link') }}">
                                <i class="fa-regular fa-link text-base" aria-hidden="true"></i>
                            </button>
                        @endif
                        @can('delete', $zone)
                            <form method="POST" action="{{ route('zones.destroy', $zone) }}" onsubmit="submitForm(event)">
                                <button type="submit" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" aria-label="{{ __('Delete :name', ['name' => $zone->name]) }}" data-pc-tooltip="{{ __('Delete') }}"
                                    data-pc-confirm="{{ __('Delete :name?', ['name' => $zone->name]) }}"
                                    data-pc-confirm-text="{{ $zone->forms_count
                                        ? trans_choice('Its sheets and rows are deleted. :count form reads its link and loses those choices.|Its sheets and rows are deleted. :count forms read its link and lose those choices.', $zone->forms_count)
                                        : __('Its sheets and rows are deleted, and forms using its link lose those choices.') }}"
                                    data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Delete') }}">
                                    <i class="fa-regular fa-trash-can text-base" aria-hidden="true"></i>
                                </button>
                            </form>
                        @endcan
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>

    @include('app.zones.partials.add-zone')
</x-layout-app>
