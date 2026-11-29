{{--
    The overview's stats: responses in all (and the last 7 days), this week against the one before, the latest response
    and, with a flag group, how many await a flag (the oldest's age; it opens the responses filtered to the unflagged).
--}}
@php
    $change = $stats['prev7'] ? (int) round(($stats['last7'] - $stats['prev7']) / $stats['prev7'] * 100) : null;
    // the responses table's filters, as its filter panel sends them (?filters=, base64url JSON)
    $unflaggedFilter = strtr(base64_encode(json_encode(['rules' => [['question' => App\Support\SubmissionFilters::FLAG, 'operator' => 'in', 'value' => [App\Support\SubmissionFilters::UNFLAGGED]]]])), '+/', '-_');
@endphp

<div class="pc-stat-grid mb-6">
    <x-stat icon="inbox" tone="brand" :label="__('Responses')" :value="number_format($stats['total'])" :href="route('forms.responses', $form)">
        {{ $stats['last7'] ? __('+:count in the last 7 days', ['count' => number_format($stats['last7'])]) : __('None in the last 7 days') }}
    </x-stat>
    <x-stat icon="calendar-check" tone="ink" :label="__('This week')" :value="number_format($stats['last7'])">
        @if ($change !== null)
            <span @class(['text-pc-success-ink' => $change >= 0, 'text-pc-danger-ink' => $change < 0])>{{ ($change > 0 ? '+' : '').$change }}%</span>
            {{ __('against :count the week before', ['count' => number_format($stats['prev7'])]) }}
        @else
            {{ __(':count the week before', ['count' => number_format($stats['prev7'])]) }}
        @endif
    </x-stat>
    <x-stat icon="clock" tone="ink" :label="__('Last response')" :value="$stats['lastAt'] ? $stats['lastAt']->diffForHumans(['short' => true]) : '—'">
        {{ $stats['lastAt'] ? $stats['lastAt']->format('j M Y, H:i') : __('No responses yet') }}
    </x-stat>
    @if ($flagStats)
        <x-stat icon="bookmark" tone="ink" :label="__('Awaiting flag')" :value="number_format($flagStats['unflagged'])" :href="route('forms.responses', [$form, 'filters' => $unflaggedFilter])">
            {{ $flagStats['oldestUnflagged'] ? __('Oldest :age', ['age' => $flagStats['oldestUnflagged']->diffForHumans(['short' => true])]) : __('All flagged') }}
        </x-stat>
    @endif
</div>
