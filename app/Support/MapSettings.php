<?php

namespace App\Support;

/**
 * MapSettings
 *
 * The install's maps (Admin › Settings › Maps), used by every map that hasn't its own tiles: Geo Location questions
 * in forms, previews, the builder and responses, and Visualize's map cards. A provider and its style (a key for those
 * that need one), or the install's own tile server; and where place search goes (OpenStreetMap's Nominatim, the
 * install's own, or nowhere). Each provider's details are kept apart (Settings "maps.{provider}"), so switching back
 * doesn't lose a key. Keys aren't secret: they're in every tile address a browser loads, so providers limit them to a
 * site's address instead.
 *
 *   MapSettings::client(); // ['tiles' => ..., 'darkTiles' => ?..., 'attribution' => ..., 'maxZoom' => 19, 'search' => ?...]
 */
class MapSettings
{
    /** The providers, in the list's order; "custom" is the install's own tile server. */
    const PROVIDERS = ['openstreetmap', 'carto', 'maptiler', 'esri', 'custom'];

    /** Providers that need a key. */
    const KEYED = ['carto', 'maptiler'];

    /** Each provider's styles: key => [tile address, label]; CARTO's "auto" follows light or dark mode. */
    const STYLES = [
        'openstreetmap' => [
            'standard' => ['https://tile.openstreetmap.org/{z}/{x}/{y}.png', 'Standard'],
            'humanitarian' => ['https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png', 'Humanitarian'],
        ],
        'carto' => [
            'light' => ['https://{s}.basemaps.cartocdn.com/rastertiles/light_all/{z}/{x}/{y}{r}.png', 'Light (Positron)'],
            'dark' => ['https://{s}.basemaps.cartocdn.com/rastertiles/dark_all/{z}/{x}/{y}{r}.png', 'Dark (Dark Matter)'],
            'voyager' => ['https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png', 'Voyager'],
            'auto' => ['', 'Light or dark, following the page'],
        ],
        'maptiler' => [
            'streets' => ['https://api.maptiler.com/maps/streets-v2/256/{z}/{x}/{y}.png', 'Streets'],
            'outdoor' => ['https://api.maptiler.com/maps/outdoor-v2/256/{z}/{x}/{y}.png', 'Outdoor'],
            'satellite' => ['https://api.maptiler.com/maps/satellite/256/{z}/{x}/{y}.jpg', 'Satellite'],
            'hybrid' => ['https://api.maptiler.com/maps/hybrid/256/{z}/{x}/{y}.jpg', 'Hybrid (satellite with roads and names)'],
        ],
        'esri' => [
            'imagery' => ['https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', 'World Imagery (satellite)'],
            'streets' => ['https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', 'World Street Map'],
        ],
    ];

    /** Where place search goes. */
    const SEARCHES = ['nominatim', 'custom', 'off'];

    /** OpenStreetMap's place search. */
    const NOMINATIM = 'https://nominatim.openstreetmap.org/search';

    /** The OpenStreetMap credit every map built on its data carries. */
    const OSM_CREDIT = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

    /** The chosen provider. */
    public static function provider(): string
    {
        $provider = Settings::get('maps.provider');

        return in_array($provider, self::PROVIDERS, true) ? $provider : 'openstreetmap';
    }

    /**
     * A provider's saved details (style, key; or the own server's url, attribution, max_zoom), empty when none.
     *
     * @return array<string, mixed>
     */
    public static function details(string $provider): array
    {
        $details = Settings::get("maps.{$provider}");

        return is_array($details) ? $details : [];
    }

    /** Where place search goes: nominatim, custom or off. */
    public static function search(): string
    {
        $search = Settings::get('maps.search');

        return in_array($search, self::SEARCHES, true) ? $search : 'nominatim';
    }

    /** The own search server's address (Nominatim-compatible), or null. */
    public static function searchUrl(): ?string
    {
        $url = Settings::get('maps.search_url');

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * A provider's map as a browser loads it: its tile address (with the key), a dark one for "auto", its credit and
     * how far it zooms.
     *
     * @param  array<string, mixed>  $details
     * @return array{tiles: string, darkTiles: ?string, attribution: string, maxZoom: int}
     */
    public static function tiles(string $provider, array $details): array
    {
        $style = self::style($provider, $details['style'] ?? null);
        $key = is_string($details['key'] ?? null) ? rawurlencode(trim($details['key'])) : '';
        $address = fn (string $style) => self::STYLES[$provider][$style][0].(in_array($provider, self::KEYED, true) ? '?key='.$key : '');

        return match ($provider) {
            'carto' => [
                'tiles' => $address($style === 'auto' ? 'light' : $style),
                'darkTiles' => $style === 'auto' ? $address('dark') : null,
                'attribution' => self::OSM_CREDIT.', &copy; <a href="https://carto.com/attributions">CARTO</a>',
                'maxZoom' => 20,
            ],
            'maptiler' => [
                'tiles' => $address($style),
                'darkTiles' => null,
                'attribution' => '<a href="https://www.maptiler.com/copyright/">&copy; MapTiler</a> '.self::OSM_CREDIT,
                'maxZoom' => in_array($style, ['satellite', 'hybrid'], true) ? 20 : 19,
            ],
            'esri' => [
                'tiles' => $address($style),
                'darkTiles' => null,
                'attribution' => $style === 'imagery'
                    ? 'Tiles &copy; Esri &mdash; Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community'
                    : 'Tiles &copy; Esri &mdash; Source: Esri, DeLorme, NAVTEQ, USGS, Intermap, iPC, NRCAN, Esri Japan, METI, Esri China (Hong Kong), Esri (Thailand), TomTom',
                'maxZoom' => $style === 'imagery' ? 19 : 18,
            ],
            'custom' => [
                'tiles' => (string) ($details['url'] ?? ''),
                'darkTiles' => null,
                'attribution' => (string) ($details['attribution'] ?? ''),
                'maxZoom' => max(1, min(22, (int) ($details['max_zoom'] ?? 19))),
            ],
            default => [
                'tiles' => $address($style),
                'darkTiles' => null,
                'attribution' => self::OSM_CREDIT.($style === 'humanitarian'
                    ? ', tiles by the <a href="https://www.hotosm.org/">Humanitarian OpenStreetMap Team</a>, hosted by <a href="https://openstreetmap.fr/">OpenStreetMap France</a>'
                    : ''),
                'maxZoom' => 19,
            ],
        };
    }

    /**
     * What a page's maps need: the chosen provider's map, and the search address (null when search is off).
     *
     * @return array{tiles: string, darkTiles: ?string, attribution: string, maxZoom: int, search: ?string}
     */
    public static function client(): array
    {
        $provider = self::provider();
        $tiles = self::tiles($provider, self::details($provider));
        // a provider that needs a key but has none, or an own server without an address, falls back to OpenStreetMap
        if ($tiles['tiles'] === '' || (in_array($provider, self::KEYED, true) && blank(self::details($provider)['key'] ?? null))) {
            $tiles = self::tiles('openstreetmap', []);
        }

        return $tiles + ['search' => match (self::search()) {
            'off' => null,
            'custom' => self::searchUrl() ?? self::NOMINATIM,
            default => self::NOMINATIM,
        }];
    }

    /** A provider's style, or its first when the one asked for isn't one of them. */
    public static function style(string $provider, mixed $style): string
    {
        $styles = self::STYLES[$provider] ?? [];

        return is_string($style) && isset($styles[$style]) ? $style : (string) array_key_first($styles);
    }

    /**
     * Whether a host is on the local network (where a tile or search server may answer over plain http): localhost, a
     * name without dots or under a local suffix, or a private address.
     */
    public static function isLocalHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));
        if ($host === 'localhost' || ! str_contains($host, '.') || preg_match('/\.(local|lan|internal|home|test|localhost)$/', $host)) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return false;
    }
}
