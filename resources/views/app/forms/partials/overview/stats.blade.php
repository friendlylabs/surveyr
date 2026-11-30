{{--
    The overview's figures (pc-overview-stats): responses in all (and this week's), this week against the one before,
    the latest response and, with a flag group, how many await a flag (opening the responses filtered to them). A
    column beside the chart on large screens, a compact row above it below that.
--}}
@php
    $change = $stats['prev7'] ? (int) round(($stats['last7'] - $stats['prev7']) / $stats['prev7'] * 100) : null;
    // the responses table's filters, as its filter panel sends them (?filters=, base64url JSON)
    $unflaggedFilter = strtr(base64_encode(json_encode(['rules' => [['question' => App\Support\SubmissionFilters::FLAG, 'operator' => 'in', 'value' => [App\Support\SubmissionFilters::UNFLAGGED]]]])), '+/', '-_');
    $figures = [
        ['inbox', 'text-pc-brand', number_format($stats['total']), __('Responses'), route('forms.responses', $form),
            $stats['last7'] ? __('+:count this week', ['count' => number_format($stats['last7'])]) : __('None this week')],
        ['calendar-check', 'text-pc-info', number_format($stats['last7']), __('This week'), null,
            $change !== null ? __(':change against last week', ['change' => ($change > 0 ? '+' : '').$change.'%']) : __(':count last week', ['count' => number_format($stats['prev7'])])],
        // its value says it all ("1d ago"); its name goes in the line under it, like the others' notes
        ['clock', 'text-pc-warning', $stats['lastAt'] ? $stats['lastAt']->diffForHumans(['short' => true]) : '—', null, null, __('Last response')],
    ];
    if ($flagStats) {
        $figures[] = ['bookmark', 'text-pc-success', number_format($flagStats['unflagged']), __('Awaiting flag'), route('forms.responses', [$form, 'filters' => $unflaggedFilter]),
            $flagStats['oldestUnflagged'] ? __('Oldest :age', ['age' => $flagStats['oldestUnflagged']->diffForHumans(['short' => true])]) : __('All flagged')];
    }
@endphp

<div class="pc-overview-stats">
    @foreach ($figures as [$icon, $tone, $value, $label, $href, $hint])
        @php($tag = $href ? 'a' : 'div')
        <{{ $tag }} @if ($href) href="{{ $href }}" @endif class="pc-overview-stat">
            <i class="fa-duotone fa-{{ $icon }} pc-overview-stat-icon {{ $tone }}" aria-hidden="true"></i>
            <span class="min-w-0">
                <span class="flex flex-wrap items-baseline gap-x-1.5">
                    <span class="pc-overview-stat-value">{{ $value }}</span>
                    @if ($label)<span class="pc-overview-stat-label">{{ $label }}</span>@endif
                </span>
                <span class="block truncate text-xs text-pc-muted">{{ $hint }}</span>
            </span>
        </{{ $tag }}>
    @endforeach
</div>
