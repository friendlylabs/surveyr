{{-- A section's block in the studio's inspector: what it holds, its charts (each selects that chart) and Attach chart. $section, $index --}}
<div class="pc-studio-inspect" data-studio-inspect="section:{{ $section['id'] }}" hidden>
    <div class="pc-studio-inspect-head">
        <span class="pc-studio-kicker">{{ __('Section') }} <span data-studio-number>{{ $index + 1 }}</span></span>
        <span class="pc-badge pc-badge-neutral">{{ $section['charts'] ? trans_choice(':count chart|:count charts', count($section['charts'])) : __('Text') }}</span>
    </div>
    <p class="m-0 text-[15px] font-semibold text-pc-ink" data-studio-inspect-title="{{ $section['id'] }}">{{ $section['title'] !== '' ? $section['title'] : __('Untitled section') }}</p>
    <p class="pc-studio-note">{{ __('Type its title and text on the page; they save as you type. One chart sits beside the text, more go two across under it.') }}</p>

    <div class="flex flex-col gap-1.5">
        <span class="pc-label">{{ __('Charts') }}</span>
        @if ($section['charts'])
            <ul class="pc-studio-list">
                @foreach ($section['charts'] as $chart)
                    <li>
                        <button type="button" class="pc-studio-row" data-studio-select="chart:{{ $chart['id'] }}">
                            <span class="pc-studio-dot pc-studio-dot-{{ $panels[$chart['form']]['colour'] ?? 0 }}" aria-hidden="true"></span>
                            <span class="min-w-0 flex-1 truncate">{{ $summaries[$chart['id']]['title'] }}</span>
                            <i class="fa-regular fa-chevron-right text-xs text-pc-muted rtl:-scale-x-100" aria-hidden="true"></i>
                        </button>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="pc-studio-note">{{ __('None yet.') }}</p>
        @endif
        <button type="button" class="pc-btn pc-btn-secondary pc-btn-sm self-start" data-studio-attach="{{ route('reports.charts.store', [$report, $section['id']]) }}">
            <i class="fa-regular fa-chart-simple" aria-hidden="true"></i>{{ __('Attach chart') }}
        </button>
    </div>
</div>
