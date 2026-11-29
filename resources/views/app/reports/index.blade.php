{{-- Reports (ReportsController@index): the reports the user can read, newest change first --}}
<x-layout-app :title="__('Reports')">
    <x-slot:header>
        <div class="ms-auto flex items-center gap-2">
            <button type="button" class="pc-btn pc-btn-primary" data-pc-trigger="modal" data-pc-target="#addReport">
                <i class="fa-regular fa-plus" aria-hidden="true"></i><span class="pc-btn-label">{{ __('New report') }}</span>
            </button>
        </div>
    </x-slot:header>

    <x-table :paginator="$reports" :label="__('Reports')" :filterable="$hasReports">
        <x-slot:search>
            <x-search :placeholder="__('Search reports')" />
        </x-slot:search>

        <x-slot:head>
            <th>{{ __('Report') }}</th>
            <th class="pc-col-more">{{ __('Forms') }}</th>
            <th class="pc-col-more">{{ __('Status') }}</th>
            <th class="pc-col-hide">{{ __('Updated') }}</th>
            <th class="w-12"><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        <x-slot:empty>
            @if (request()->filled('q'))
                <x-empty icon="magnifying-glass" :title="__('No reports match')">
                    <div class="max-w-xs">{{ __('Try another search.') }}</div>
                </x-empty>
            @else
                <x-empty icon="file-chart-column" :title="__('No reports yet')">
                    <div class="max-w-xs">{{ __('A report sets your forms\' charts beside your own words, to read on screen, print or share.') }}</div>
                </x-empty>
            @endif
        </x-slot:empty>

        @foreach ($reports as $report)
            <tr>
                <td>
                    <a href="{{ route('reports.show', $report) }}" class="block min-w-0 text-pc-text no-underline hover:text-pc-ink">
                        <span class="block truncate font-bold text-pc-ink">{{ $report->title }}</span>
                        @if ($report->description)<span class="block truncate text-xs text-pc-muted">{{ $report->description }}</span>@endif
                    </a>
                </td>
                <td class="pc-col-more max-w-64">
                    <span class="block truncate text-[13px] text-pc-text-2" title="{{ $report->forms->pluck('title')->implode(', ') }}">{{ $report->forms->pluck('title')->implode(', ') ?: '—' }}</span>
                </td>
                <td class="pc-col-more">
                    @if (! $report->published_at)
                        <span class="pc-badge pc-badge-neutral">{{ __('Draft') }}</span>
                    @else
                        <span class="pc-badge pc-badge-success">{{ __('Published') }}</span>
                        @if ($report->share_key)<span class="pc-badge pc-badge-neutral" data-pc-tooltip="{{ __('Anyone with the link can read it') }}"><i class="fa-regular fa-link" aria-hidden="true"></i>{{ __('Shared') }}</span>@endif
                    @endif
                </td>
                <td class="pc-col-hide text-[13px] text-pc-text-2">{{ $report->updated_at->diffForHumans() }}</td>
                <td class="text-end">
                    <div class="pc-dropdown">
                        <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="dropdown" data-pc-target="#reportMenu-{{ $report->hash }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Actions for :name', ['name' => $report->title]) }}">
                            <i class="fa-regular fa-ellipsis-vertical text-base" aria-hidden="true"></i>
                        </button>
                        <div id="reportMenu-{{ $report->hash }}" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                            <a href="{{ route('reports.show', $report) }}" class="pc-dropdown-item" role="menuitem">
                                <i class="fa-regular fa-arrow-up-right-from-square text-base" aria-hidden="true"></i>{{ __('Open') }}
                            </a>
                            @can('update', $report)
                                <a href="{{ route('reports.edit', $report) }}" class="pc-dropdown-item" role="menuitem">
                                    <i class="fa-regular fa-pen-ruler text-base" aria-hidden="true"></i>{{ __('Edit report') }}
                                </a>
                                {{-- the payload fills the shared details modal (app.js [data-pc-edit]) --}}
                                @php($detailsPayload = ['action' => route('reports.update', $report), 'subtitle' => $report->title, 'fields' => ['title' => $report->title, 'description' => $report->description]])
                                <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-pc-edit="#editReport" data-pc-payload="{{ json_encode($detailsPayload) }}">
                                    <i class="fa-regular fa-pen text-base" aria-hidden="true"></i>{{ __('Details') }}
                                </button>
                                <a href="{{ route('reports.show', [$report, 'share' => 1]) }}" class="pc-dropdown-item" role="menuitem">
                                    <i class="fa-regular fa-link text-base" aria-hidden="true"></i>{{ __('Share') }}
                                </a>
                            @endcan
                            @can('delete', $report)
                                <div class="pc-dropdown-divider"></div>
                                <form method="POST" action="{{ route('reports.destroy', $report) }}" onsubmit="submitForm(event)">
                                    <button type="submit" class="pc-dropdown-item pc-dropdown-item-danger w-full" role="menuitem" data-pc-dismiss="dropdown"
                                        data-pc-confirm="{{ __('Delete :name?', ['name' => $report->title]) }}" data-pc-confirm-text="{{ __('The report goes, and its public link stops working; its forms and responses stay.') }}"
                                        data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Delete') }}">
                                        <i class="fa-regular fa-trash-can text-base" aria-hidden="true"></i>{{ __('Delete') }}
                                    </button>
                                </form>
                            @endcan
                        </div>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>

    @include('app.reports.partials.add-report')
    @include('app.reports.partials.update-report')
</x-layout-app>
