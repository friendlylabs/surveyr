{{--
    A flag as the app shows it: a badge tinted with its colour (app.css .pc-flag mixes the tint and text from it, so any
    colour reads in light and dark mode). $flag = {key, label, color}, or null for an unflagged response (a neutral
    "Unflagged" badge, or nothing with :quiet="true").
      <x-flag :flag="$group->flag($submission->flag)" />
--}}
@props(['flag' => null, 'quiet' => false])

@if ($flag)
    <span {{ $attributes->class('pc-badge pc-flag') }} style="--pc-flag: {{ $flag['color'] }}">{{ $flag['label'] }}</span>
@elseif (! $quiet)
    <span {{ $attributes->class('pc-badge pc-badge-neutral rounded-full') }}>{{ __('Unflagged') }}</span>
@endif
