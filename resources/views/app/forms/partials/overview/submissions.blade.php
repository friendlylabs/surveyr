{{--
    The overview's Submissions section: the ways into the form's responses, as a table. "All submissions", then the
    form's saved views (shared with everyone on it, with their rules in words): each with this week's new responses,
    its share of all, who saved it, the latest change and its count. New view is the filter button in the page head
    (partials/overview/add-view); a view's menu edits or deletes it.
--}}
@php($share = fn (int $count) => $stats['total'] ? round($count / $stats['total'] * 100).'%' : '—')

<x-section id="formViews" :title="__('Submissions')" :description="__('Open every response, or a saved view of them.')">
    <x-table :label="__('Submissions')">
        <x-slot:head>
            <th>{{ __('View') }}</th>
            <th class="pc-col-more text-end">{{ __('This week') }}</th>
            <th class="pc-col-more text-end">{{ __('Share') }}</th>
            <th class="pc-col-hide">{{ __('Saved by') }}</th>
            <th class="pc-col-more">{{ __('Last change') }}</th>
            <th class="text-end">{{ __('Responses') }}</th>
            <th class="w-12"><span class="sr-only">{{ __('Actions') }}</span></th>
        </x-slot:head>

        <tr>
            <td>
                <a href="{{ route('forms.responses', $form) }}" class="flex items-center gap-3 text-pc-text no-underline hover:text-pc-ink">
                    <span class="pc-view-icon" aria-hidden="true"><i class="fa-regular fa-layer-group text-base"></i></span>
                    <span class="min-w-0">
                        <span class="block truncate font-bold text-pc-ink">{{ __('All submissions') }}</span>
                        <span class="block truncate text-xs text-pc-muted">
                            {{ __('Every response to this form') }}@if ($archived) · {{ trans_choice(':count archived|:count archived', $archived, ['count' => number_format($archived)]) }}@endif
                        </span>
                    </span>
                </a>
            </td>
            <td class="pc-col-more text-end tabular-nums">{{ number_format($stats['last7']) }}</td>
            <td class="pc-col-more text-end tabular-nums">{{ $share($stats['total']) }}</td>
            <td class="pc-col-hide text-pc-muted">—</td>
            <td class="pc-col-more whitespace-nowrap text-pc-text-2">
                {{ $stats['lastAt'] ? __('Response :time', ['time' => $stats['lastAt']->diffForHumans()]) : '—' }}
            </td>
            <td class="text-end font-semibold tabular-nums">{{ number_format($stats['total']) }}</td>
            <td></td>
        </tr>

        @foreach ($views as $view)
            <tr>
                <td>
                    <a href="{{ route('forms.responses', [$form, 'view' => $view]) }}" class="flex items-center gap-3 text-pc-text no-underline hover:text-pc-ink">
                        <span class="pc-view-icon" aria-hidden="true"><i class="fa-regular fa-filter text-base"></i></span>
                        <span class="min-w-0">
                            <span class="block truncate font-bold text-pc-ink">{{ $view->name }}</span>
                            @if ($view->description)<span class="block truncate text-xs text-pc-muted">{{ $view->description }}</span>@endif
                            @if ($view->summary)
                                <span class="mt-1.5 flex flex-wrap gap-1">
                                    @foreach ($view->summary as $line)<span class="pc-badge pc-badge-neutral max-w-full truncate">{{ $line }}</span>@endforeach
                                </span>
                            @endif
                        </span>
                    </a>
                </td>
                <td class="pc-col-more text-end tabular-nums">{{ number_format($view->matchesThisWeek) }}</td>
                <td class="pc-col-more text-end tabular-nums">{{ $share($view->matches) }}</td>
                <td class="pc-col-hide">
                    @if ($view->user)
                        <span class="flex items-center gap-2 whitespace-nowrap text-pc-text-2"><x-avatar :user="$view->user" size="sm" />{{ $view->user->name }}</span>
                    @else
                        <span class="text-pc-muted">—</span>
                    @endif
                </td>
                <td class="pc-col-more whitespace-nowrap text-pc-text-2">{{ __('Updated :time', ['time' => $view->updated_at->diffForHumans()]) }}</td>
                <td class="text-end font-semibold tabular-nums">{{ number_format($view->matches) }}</td>
                <td>
                    @if ($view->canChange)
                        <div class="pc-dropdown">
                            <button type="button" class="pc-btn pc-btn-ghost pc-btn-icon pc-btn-sm" data-pc-trigger="dropdown" data-pc-target="#viewMenu-{{ $view->hash }}" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Actions for :name', ['name' => $view->name]) }}">
                                <i class="fa-regular fa-ellipsis-vertical text-base" aria-hidden="true"></i>
                            </button>
                            <div id="viewMenu-{{ $view->hash }}" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                                <a href="{{ route('forms.responses', [$form, 'view' => $view, 'filter' => 1]) }}" class="pc-dropdown-item" role="menuitem">
                                    <i class="fa-regular fa-pen text-base" aria-hidden="true"></i>{{ __('Edit filters') }}
                                </a>
                                <div class="pc-dropdown-divider"></div>
                                <form method="POST" action="{{ route('forms.views.destroy', [$form, $view]) }}" onsubmit="submitForm(event)">
                                    <button type="submit" class="pc-dropdown-item pc-dropdown-item-danger w-full" role="menuitem" data-pc-dismiss="dropdown"
                                        data-pc-confirm="{{ __('Delete :name?', ['name' => $view->name]) }}" data-pc-confirm-text="{{ __('The view goes; its responses stay.') }}"
                                        data-pc-confirm-icon="danger" data-pc-confirm-button="{{ __('Delete') }}">
                                        <i class="fa-regular fa-trash-can text-base" aria-hidden="true"></i>{{ __('Delete') }}
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-table>
</x-section>
