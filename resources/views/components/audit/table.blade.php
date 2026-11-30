{{--
    The audit log's table, shared by a workspace's page and Admin's: when, who (a person, an integration key or the
    system, and whether through the API), what (the event and what it was done to, by its name then), the details
    (what changed, from → to) and where from. The search and kind filter come first; Admin adds a workspace filter.
      <x-audit.table :entries="$entries" :has-entries="$hasEntries" :categories="$categories" :workspace-options="[]" />
--}}
@props(['entries', 'hasEntries' => true, 'categories' => [], 'workspaceOptions' => [], 'showWorkspace' => false])

@php
    // a detail's value as text
    $show = function (mixed $value) use (&$show): string {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? __('Yes') : __('No'),
            is_array($value) => array_is_list($value) ? (implode(', ', array_map($show, $value)) ?: '—') : json_encode($value),
            default => (string) $value,
        };
    };
@endphp

<x-table :paginator="$entries" :label="__('Audit log')" :filterable="$hasEntries">
    {{-- filter order: text inputs, then selects --}}
    <x-slot:search>
        <x-search :placeholder="__('Search people, records, events')" />
    </x-slot:search>

    <x-slot:filters>
        <x-filter name="category" :options="$categories" :all="__('Every kind')" />
        @if ($workspaceOptions)
            <x-filter name="workspace" :options="$workspaceOptions" :all="__('Everywhere')" />
        @endif
    </x-slot:filters>

    <x-slot:head>
        <th>{{ __('When') }}</th>
        <th>{{ __('What') }}</th>
        <th class="pc-col-more">{{ __('Who') }}</th>
        <th class="pc-col-more">{{ __('Details') }}</th>
        <th class="pc-col-hide">{{ __('From') }}</th>
    </x-slot:head>

    <x-slot:empty>
        <x-empty icon="clock-rotate-left" :title="$hasEntries ? __('Nothing matches') : __('Nothing recorded yet')">
            <div class="max-w-xs">{{ $hasEntries ? __('Try other words, or another kind.') : __('Sign-ins, changes to settings and to forms, responses and zones show here as they happen.') }}</div>
        </x-empty>
    </x-slot:empty>

    @foreach ($entries as $entry)
        <tr>
            <td class="whitespace-nowrap text-[13px] text-pc-text-2" title="{{ $entry->created_at->format('j M Y, H:i:s') }}">
                {{ $entry->created_at->diffForHumans() }}
                <span class="block font-pc-mono text-[11px] text-pc-muted">{{ $entry->created_at->format('j M, H:i') }}</span>
            </td>
            <td>
                <span class="flex items-center gap-2">
                    <span @class(['pc-dot pc-dot-sm flex-none', 'pc-dot-danger' => $entry->category() === 'security', 'pc-dot-warning' => $entry->category() === 'admin', 'pc-dot-info' => $entry->category() === 'data'])
                        data-pc-tooltip="{{ $categories[$entry->category()] ?? '' }}"></span>
                    <span class="truncate font-medium text-pc-ink">{{ $entry->label() }}</span>
                </span>
                @if ($entry->subject_label || ($showWorkspace && $entry->workspace))
                    <span class="block truncate text-xs text-pc-muted">
                        {{ $entry->subject_label }}@if ($showWorkspace && $entry->workspace)<span class="text-pc-muted"> · {{ $entry->workspace->name }}</span>@endif
                    </span>
                @endif
            </td>
            <td class="pc-col-more text-[13px]">
                <span class="block truncate text-pc-ink">{{ $entry->actor_name ?: ($entry->actor_type === 'system' ? __('The system') : __('Someone unknown')) }}</span>
                <span class="block text-xs text-pc-muted">
                    {{ match ($entry->actor_type) { 'integration' => __('API key'), 'system' => __('Automatic'), default => __('Person') } }}@if ($entry->via === 'api') · {{ __('API') }}@endif
                </span>
            </td>
            <td class="pc-col-more text-xs text-pc-text-2">
                @if ($entry->properties)
                    <ul class="m-0 flex max-w-80 list-none flex-col gap-0.5 p-0">
                        @foreach ($entry->properties as $key => $detail)
                            <li class="truncate" title="{{ is_array($detail) && array_key_exists('from', $detail) ? $show($detail['from']).' → '.$show($detail['to']) : $show($detail) }}">
                                <span class="text-pc-muted">{{ str_replace('_', ' ', $key) }}:</span>
                                @if (is_array($detail) && array_key_exists('from', $detail) && array_key_exists('to', $detail))
                                    {{ $show($detail['from']) }} → {{ $show($detail['to']) }}
                                @else
                                    {{ $show($detail) }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <span class="text-pc-muted">—</span>
                @endif
            </td>
            <td class="pc-col-hide whitespace-nowrap font-pc-mono text-[11px] text-pc-muted" title="{{ $entry->user_agent }}">{{ $entry->ip_address ?? ($entry->via === 'console' ? __('Scheduled') : '—') }}</td>
        </tr>
    @endforeach
</x-table>
