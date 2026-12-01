{{--
    On a demo install (SURVEYR_DEMO, PreventChangesInDemo): a notice pinned to the foot of the page saying what can't be
    changed there. Renders nothing elsewhere.
      <x-demo-notice :message="__('This is a demo: settings can be looked at but not saved.')" />
--}}
@props(['message'])

@if (config('surveyr.demo'))
    <div class="sticky bottom-0 mt-auto bg-pc-sheet">
        <div class="pc-alert pc-alert-warning" role="status">{{ $message }}</div>
    </div>
@endif
