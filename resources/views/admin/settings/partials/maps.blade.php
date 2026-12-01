{{-- Maps (MapSettings): the provider every map uses, place search, and a live preview (resources/js/admin/map-preview.js) --}}
<form method="POST" action="{{ route('admin.settings.maps') }}" onsubmit="submitForm(event)" novalidate class="pc-settings-panel" aria-labelledby="mapsSettingsTitle" data-map-form>
    <header class="pc-settings-head">
        <h2 id="mapsSettingsTitle" class="pc-section-title">{{ __('Maps') }}</h2>
        <p class="pc-section-desc">{{ __('The map behind every location question and Visualize map, unless a question sets its own. Respondents\' browsers load the map and search places straight from the service you pick, so it sees their requests.') }}</p>
    </header>
    <div class="pc-settings-body">
        <div class="flex max-w-160 flex-col gap-5">
            {{-- the provider and place search side by side, 4:6 --}}
            <div class="grid gap-5 sm:grid-cols-10 sm:gap-4">
                <div class="sm:col-span-4">
                    <x-form.select id="mapProvider" name="map_provider" :label="__('Map provider')" :options="collect($mapProviders)->map(fn ($provider) => $provider[0])->all()" :selected="$mapProvider" :search="false" data-map-provider />
                    @foreach ($mapProviders as $key => [$name, $hint])
                        <p class="pc-field-hint" data-map-hint="{{ $key }}" @if ($mapProvider !== $key) hidden @endif>{{ $hint }}</p>
                    @endforeach
                </div>
                <div class="sm:col-span-6">
                    <x-form.select id="mapSearch" name="map_search" :label="__('Place search')" :options="['nominatim' => __('OpenStreetMap search (Nominatim)'), 'custom' => __('Your own search server'), 'off' => __('Off')]" :selected="$mapSearch" :search="false" data-map-search
                        :hint="__('Used by location questions\' search. Off hides the search button.')" />
                </div>
            </div>
            <div data-map-search-fields @if ($mapSearch !== 'custom') hidden @endif>
                <x-form.input id="mapSearchUrl" name="map_search_url" type="url" :label="__('Search address')" :value="$mapSearchUrl ?? ''" autocomplete="off" required
                    placeholder="https://nominatim.example.org/search" :hint="__('A Nominatim-compatible search address.')" />
            </div>

            {{-- each provider keeps its own fields, so switching back doesn't lose a key --}}
            @foreach ($mapStyles as $provider => $styles)
                <div class="flex flex-col gap-4" data-map-fields="{{ $provider }}" @if ($mapProvider !== $provider) hidden @endif>
                    <x-form.select :id="$provider.'MapStyle'" :name="$provider.'_style'" :label="__('Style')" :options="$styles" :selected="$mapDetails[$provider]['style'] ?? array_key_first($styles)" :search="false" data-map-style />
                    @if (in_array($provider, App\Support\MapSettings::KEYED, true))
                        <x-form.input :id="$provider.'MapKey'" :name="$provider.'_key'" :label="__('API key')" :value="$mapDetails[$provider]['key'] ?? ''" autocomplete="off" required data-map-key
                            :hint="__('It shows in every tile address browsers load, so limit it to this site\'s address in the provider\'s dashboard.')" />
                    @endif
                </div>
            @endforeach

            <div class="flex flex-col gap-4" data-map-fields="custom" @if ($mapProvider !== 'custom') hidden @endif>
                <x-form.input id="customMapUrl" name="custom_url" :label="__('Tile address')" :value="$mapDetails['custom']['url'] ?? ''" autocomplete="off" required data-map-url
                    placeholder="https://tiles.example.org/{z}/{x}/{y}.png" :hint="__('With {z}, {x} and {y} where the zoom and tile numbers go; {s} for subdomains and {r} for sharper tiles if the server has them.')" />
                <x-form.input id="customMapCredit" name="custom_attribution" :label="__('Credit')" :value="$mapDetails['custom']['attribution'] ?? ''" autocomplete="off" data-map-credit
                    placeholder="© OpenStreetMap contributors" :hint="__('Shown in the corner of every map, as the tiles\' licence asks. Plain links are kept.')" />
                <x-form.input id="customMapZoom" name="custom_max_zoom" type="number" min="1" max="22" :label="__('Maximum zoom')" :value="$mapDetails['custom']['max_zoom'] ?? 19" data-map-zoom />
            </div>


            <div class="flex flex-col gap-1.5">
                <span class="pc-label">{{ __('Preview') }}</span>
                <div class="pc-map-preview" data-map-preview data-map-catalog="{{ json_encode($mapCatalog) }}" role="img" aria-label="{{ __('Preview of the chosen map') }}"></div>
                <p class="pc-field-hint">{{ __('Loaded in your browser, as respondents will see it. Broken or watermarked tiles mean the address or key isn\'t right.') }}</p>
            </div>
        </div>
    </div>
    <footer class="pc-settings-foot">
        <button type="submit" class="pc-btn pc-btn-primary" @disabled(config('surveyr.demo'))>{{ __('Save maps') }}</button>
    </footer>
</form>
