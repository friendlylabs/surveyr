{{--
    A zone (ZonesController@show), run in the browser by the sheet library (resources/js/libs/surveyr_sheets, resources/js/zones/index.js):
    every sheet comes down at once; the grid fills the page under its head, the sheet tabs run along the bar at the
    bottom, and adding, renaming, deleting and switching sheets, importing and exporting files all happen in the
    browser, only the changes going back. Its settings and public link open in a modal.
--}}
<x-layout-app :title="$zone->name" :subtitle="$zone->description" :contained-layout="false">
    @push('head')
        @vite('resources/js/zones/index.js')
    @endpush

    <x-slot:header>
        <div class="ms-auto flex items-center gap-2">
            {{-- import (a file can also be dropped on the sheet) and export, then the zone's settings --}}
            @can('update', $zone)
                <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-pc-trigger="modal" data-pc-target="#importSheet" aria-label="{{ __('Import') }}" data-pc-tooltip="{{ __('Import a CSV or Excel file') }}">
                    <i class="fa-regular fa-file-import" aria-hidden="true"></i>
                </button>
            @endcan
            <div class="pc-dropdown">
                <button type="button" class="pc-btn pc-btn-secondary pc-btn-icon" data-pc-trigger="dropdown" data-pc-target="#exportMenu" aria-haspopup="menu" aria-expanded="false" aria-label="{{ __('Export') }}" data-pc-tooltip="{{ __('Export') }}">
                    <i class="fa-regular fa-file-export" aria-hidden="true"></i>
                </button>
                <div id="exportMenu" class="pc-dropdown-menu pc-dropdown-menu-end" role="menu" aria-hidden="true">
                    <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-export="xlsx">
                        <i class="fa-regular fa-file-excel text-base" aria-hidden="true"></i>{{ __('This sheet as Excel') }}
                    </button>
                    <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-export="csv">
                        <i class="fa-regular fa-file-csv text-base" aria-hidden="true"></i>{{ __('This sheet as CSV') }}
                    </button>
                    <div class="pc-dropdown-divider"></div>
                    <button type="button" class="pc-dropdown-item w-full" role="menuitem" data-pc-dismiss="dropdown" data-export="all">
                        <i class="fa-regular fa-file-spreadsheet text-base" aria-hidden="true"></i>{{ __('Every sheet as Excel') }}
                    </button>
                </div>
            </div>
            @can('update', $zone)
                <button type="button" class="pc-btn pc-btn-primary" data-pc-trigger="modal" data-pc-target="#updateZone">
                    <i class="fa-regular fa-pen" aria-hidden="true"></i><span class="pc-btn-label">{{ __('Edit') }}</span>
                </button>
            @endcan
        </div>
    </x-slot:header>

    <div class="pc-spreadsheet-frame border-t border-pc-border-soft">
        <script type="application/json" data-workbook>@json($workbook)</script>
        <div class="min-h-0 flex-1" data-sheet></div>

        <nav class="pc-spreadsheet-bar" aria-label="{{ __('Sheets') }}">
            {{-- the add button and the tabs, drawn by the sheet library (tabs.js) --}}
            <div class="flex min-w-0 flex-1 items-stretch" data-sheet-tabs></div>
            <span class="pc-spreadsheet-status" data-sheet-status></span>
            {{-- a dot while the zone's edits wait to be saved (resources/js/zones/saving.js); nothing once they're saved --}}
            @if ($canEdit)
                <span class="pc-spreadsheet-save" data-sheet-save role="status" aria-live="polite"></span>
            @endif
            <span class="pc-spreadsheet-count" data-sheet-count></span>
        </nav>
    </div>

    @can('update', $zone)
        @include('app.zones.partials.update-zone')
        @include('app.zones.partials.column')
        @include('app.zones.partials.import')
    @endcan
</x-layout-app>
