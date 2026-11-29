{{-- The forms with the most responses ($activeForms): status, total, their share of the last 30 days, the latest --}}
@php($recentTotal = max(1, $activeForms->sum('recent')))

<section id="dashActive" class="pc-card" aria-labelledby="dashActiveTitle">
    <header class="pc-card-header">
        <h2 id="dashActiveTitle" class="pc-section-title">{{ __('Most active forms') }}</h2>
        <a href="{{ route('forms') }}" class="pc-btn pc-btn-ghost pc-btn-sm">{{ __('All forms') }}</a>
    </header>

    @if ($activeForms->isEmpty())
        <x-empty class="py-10" icon="ranking-star" :title="__('No responses yet')">
            <div class="max-w-xs">{{ __('Forms rank here once responses come in.') }}</div>
        </x-empty>
    @else
        <x-table :label="__('Most active forms')">
            <x-slot:head>
                <th>{{ __('Form') }}</th>
                <th class="pc-col-more">{{ __('Status') }}</th>
                <th class="pc-col-more text-end">{{ __('Responses') }}</th>
                <th class="pc-col-more">{{ __('Last 30 days') }}</th>
                <th class="pc-col-hide text-end">{{ __('Last response') }}</th>
            </x-slot:head>

            @foreach ($activeForms as $row)
                @php($share = (int) round($row['recent'] / $recentTotal * 100))
                <tr>
                    <td>
                        <a href="{{ route('forms.show', $row['form']) }}" class="flex items-center gap-3 text-pc-text no-underline hover:text-pc-ink">
                            <span class="pc-form-tile" aria-hidden="true">{{ mb_strtoupper(mb_substr($row['form']->title, 0, 1)) }}</span>
                            <span class="block min-w-0 max-w-[28rem] truncate font-bold text-pc-ink">{{ $row['form']->title }}</span>
                        </a>
                    </td>
                    <td class="pc-col-more"><x-form-status :form="$row['form']" /></td>
                    <td class="pc-col-more text-end font-semibold tabular-nums">{{ number_format($row['total']) }}</td>
                    <td class="pc-col-more">
                        <div class="flex min-w-40 items-center gap-2">
                            <span class="w-8 text-end font-semibold tabular-nums">{{ number_format($row['recent']) }}</span>
                            <div class="pc-progress flex-1" role="progressbar" aria-label="{{ __('Share of the last 30 days') }}" aria-valuenow="{{ $share }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="pc-progress-bar" style="width: {{ $share }}%"></div>
                            </div>
                            <span class="w-9 text-xs text-pc-muted tabular-nums">{{ $share }}%</span>
                        </div>
                    </td>
                    <td class="pc-col-hide text-end whitespace-nowrap text-pc-text-2" title="{{ $row['latest']->format('j M Y, H:i') }}">{{ $row['latest']->diffForHumans() }}</td>
                </tr>
            @endforeach
        </x-table>
    @endif
</section>
