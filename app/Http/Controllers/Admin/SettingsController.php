<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\FileStorage;
use App\Support\MapSettings;
use App\Support\Settings;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * SettingsController
 *
 * The install's settings (admin/settings). Storage: where uploaded files are kept (FileStorage): on this server, in
 * Amazon S3 (or another S3-compatible store) or in Cloudflare R2. A storage's details are checked (a file written,
 * read back and deleted) before they're saved; saved secrets are never shown again, and leaving one empty keeps it.
 * Switching moves nothing: earlier files stay where they were uploaded. Maps (MapSettings): the provider and style
 * every map uses (a key for those that need one, or the install's own tile server), and where place search goes;
 * checked on a live preview in the admin's browser before saving.
 */
class SettingsController extends Controller
{
    /** The settings page, open on ?group= (the first group by default). */
    public function index(Request $request): View
    {
        // each group: its name, icon and the words its search also matches
        $this->groups = [
            'storage' => [__('Storage'), 'hard-drive', __('files uploads s3 r2 bucket')],
            'maps' => [__('Maps'), 'map', __('tiles location search provider')],
        ];
        $this->group = array_key_exists($request->query('group'), $this->groups) ? $request->query('group') : array_key_first($this->groups);

        $this->driver = FileStorage::active();
        $this->storages = [
            'local' => [__('This server'), __('Kept on this server, in storage/app/private/uploads.')],
            's3' => [__('Amazon S3'), __('An S3 bucket, or any S3-compatible store (MinIO, Backblaze B2, DigitalOcean Spaces, Wasabi) through its endpoint.')],
            'r2' => [__('Cloudflare R2'), __('An R2 bucket, with an R2 API token\'s access key.')],
        ];
        // what's saved, secrets left out (only whether there is one)
        foreach (array_keys(FileStorage::FIELDS) as $driver) {
            $details = FileStorage::details($driver);
            $this->{$driver} = array_diff_key($details, array_flip(FileStorage::SECRETS));
            $this->{$driver.'HasSecret'} = filled($details['secret'] ?? null);
        }
        $this->maxMb = round(config('surveyr.uploads.max_kb') / 1024);

        $this->mapProvider = MapSettings::provider();
        $this->mapProviders = [
            'openstreetmap' => [__('OpenStreetMap'), __('No key. Free, but its tile policy discourages heavy use: for many respondents, pick a provider or your own server.')],
            'carto' => [__('CARTO'), __('A free key (carto.com/basemaps) covers up to 5 million tiles a month. Quiet light and dark maps.')],
            'maptiler' => [__('MapTiler'), __('A free key (maptiler.com) with a monthly allowance. Streets, outdoor and satellite maps.')],
            'esri' => [__('Esri'), __('No key for basic use, under Esri\'s terms and credit. Satellite and street maps.')],
            'custom' => [__('Your own tile server'), __('Any tile server: your own, or another provider\'s address with its key in it.')],
        ];
        $this->mapStyles = collect(MapSettings::STYLES)->map(fn (array $styles) => collect($styles)->map(fn (array $style) => __($style[1]))->all())->all();
        $this->mapDetails = collect(MapSettings::PROVIDERS)->mapWithKeys(fn (string $provider) => [$provider => MapSettings::details($provider)])->all();
        $this->mapSearch = MapSettings::search();
        $this->mapSearchUrl = MapSettings::searchUrl();
        // every provider's styles as the preview loads them, the key left as __KEY__ for the one being typed
        $this->mapCatalog = collect(MapSettings::STYLES)->map(fn (array $styles, string $provider) => collect($styles)
            ->map(fn ($style, string $name) => MapSettings::tiles($provider, ['style' => $name, 'key' => '__KEY__']))->all())->all();

        return view('admin.settings.index', $this->data);
    }

    /** Saves the storage and its details, once they're checked to work. */
    public function updateStorage(Request $request): JsonResponse
    {
        [$driver, $details] = $this->storage($request);
        if ($error = FileStorage::test($driver, $details)) {
            return $this->jsonError(__('Couldn\'t use this storage: :error', ['error' => $error]), 422);
        }

        if ($driver !== 'local') {
            Settings::put("storage.{$driver}", $details);
        }
        Settings::put('storage.driver', $driver);
        FileStorage::forget();

        return $this->jsonSuccess(__('Storage saved. New uploads go to :storage.', ['storage' => $this->name($driver)]));
    }

    /** Saves the maps: the provider (its style, key or own server) and where place search goes. */
    public function updateMaps(Request $request): JsonResponse
    {
        $provider = $request->validate(['map_provider' => ['required', Rule::in(MapSettings::PROVIDERS)]])['map_provider'];
        $secure = function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && ! str_starts_with(strtolower($value), 'https://') && ! MapSettings::isLocalHost((string) parse_url($value, PHP_URL_HOST))) {
                $fail(__('Use an https address (plain http only works for a server on your own network).'));
            }
        };

        $rules = match ($provider) {
            'custom' => [
                // not the url rule: it refuses the {z} / {x} / {y} placeholders a tile address is made of
                'custom_url' => ['required', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail) {
                    $parts = parse_url(str_replace(['{s}', '{z}', '{x}', '{y}', '{r}'], ['a', '0', '0', '0', ''], (string) $value));
                    if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || blank($parts['host'] ?? null)) {
                        $fail(__('Enter a web address, starting with https://.'));
                    }
                }, $secure, function (string $attribute, mixed $value, Closure $fail) {
                    foreach (['{z}', '{x}', '{y}'] as $placeholder) {
                        if (! str_contains((string) $value, $placeholder)) {
                            $fail(__('The address needs {z}, {x} and {y} where the zoom and tile numbers go.'));

                            return;
                        }
                    }
                }],
                'custom_attribution' => ['nullable', 'string', 'max:500'],
                'custom_max_zoom' => ['nullable', 'integer', 'min:1', 'max:22'],
            ],
            default => array_filter([
                "{$provider}_style" => ['required', Rule::in(array_keys(MapSettings::STYLES[$provider]))],
                "{$provider}_key" => in_array($provider, MapSettings::KEYED, true) ? ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9_.-]+$/'] : null,
            ]),
        } + [
            'map_search' => ['required', Rule::in(MapSettings::SEARCHES)],
            'map_search_url' => ['nullable', 'required_if:map_search,custom', 'string', 'max:500', 'url:https,http', $secure],
        ];
        $input = $request->validate($rules, [], [
            'custom_url' => __('tile address'), 'custom_attribution' => __('credit'), 'custom_max_zoom' => __('maximum zoom'),
            "{$provider}_key" => __('key'), "{$provider}_style" => __('style'), 'map_search_url' => __('search address'),
        ]);

        $details = $provider === 'custom'
            ? ['url' => $input['custom_url'], 'attribution' => $input['custom_attribution'] ?? null, 'max_zoom' => isset($input['custom_max_zoom']) ? (int) $input['custom_max_zoom'] : null]
            : array_filter(['style' => $input["{$provider}_style"], 'key' => $input["{$provider}_key"] ?? null], fn ($value) => $value !== null);
        Settings::put("maps.{$provider}", $details);
        Settings::put('maps.provider', $provider);
        Settings::put('maps.search', $input['map_search']);
        Settings::put('maps.search_url', $input['map_search'] === 'custom' ? $input['map_search_url'] : null);

        return $this->jsonSuccess(__('Maps saved. Every map now uses :provider.', ['provider' => $this->mapProviderName($provider)]));
    }

    /** A map provider's name, as the save message gives it. */
    private function mapProviderName(string $provider): string
    {
        return match ($provider) {
            'carto' => __('CARTO'),
            'maptiler' => __('MapTiler'),
            'esri' => __('Esri'),
            'custom' => __('your own tile server'),
            default => __('OpenStreetMap'),
        };
    }

    /** Checks the storage works with the details given, without saving them. */
    public function testStorage(Request $request): JsonResponse
    {
        [$driver, $details] = $this->storage($request);
        if ($error = FileStorage::test($driver, $details)) {
            return $this->jsonError(__('Couldn\'t use this storage: :error', ['error' => $error]), 422);
        }

        return $this->jsonSuccess(__('Connected: :storage works.', ['storage' => $this->name($driver)]));
    }

    /**
     * The storage asked for and its details (validated; an empty secret keeps the saved one).
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function storage(Request $request): array
    {
        $driver = $request->validate(['driver' => ['required', Rule::in(FileStorage::DRIVERS)]])['driver'];
        if ($driver === 'local') {
            return [$driver, []];
        }

        $saved = FileStorage::details($driver);
        $needsSecret = blank($saved['secret'] ?? null);
        $rules = match ($driver) {
            's3' => [
                's3_key' => ['required', 'string', 'max:255'],
                's3_secret' => [$needsSecret ? 'required' : 'nullable', 'string', 'max:255'],
                's3_region' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9-]+$/'],
                's3_bucket' => ['required', 'string', 'max:255'],
                's3_endpoint' => ['nullable', 'url:https,http', 'max:255'],
                's3_path_style' => ['nullable', 'boolean'],
            ],
            'r2' => [
                'r2_account' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9]+$/'],
                'r2_key' => ['required', 'string', 'max:255'],
                'r2_secret' => [$needsSecret ? 'required' : 'nullable', 'string', 'max:255'],
                'r2_bucket' => ['required', 'string', 'max:255'],
            ],
        };
        $input = $request->validate($rules, [], [
            's3_key' => __('access key'), 's3_secret' => __('secret key'), 's3_region' => __('region'), 's3_bucket' => __('bucket'),
            's3_endpoint' => __('endpoint'), 'r2_account' => __('account ID'), 'r2_key' => __('access key'), 'r2_secret' => __('secret key'),
            'r2_bucket' => __('bucket'),
        ]);

        $details = [];
        foreach (FileStorage::FIELDS[$driver] as $field) {
            $details[$field] = $input["{$driver}_{$field}"] ?? null;
        }
        if ($driver === 's3') {
            $details['path_style'] = $request->boolean('s3_path_style');
        }
        $details['secret'] = filled($details['secret']) ? $details['secret'] : ($saved['secret'] ?? null);

        return [$driver, $details];
    }

    /** A storage's name, as the page shows it. */
    private function name(string $driver): string
    {
        return match ($driver) {
            's3' => __('Amazon S3'),
            'r2' => __('Cloudflare R2'),
            default => __('this server'),
        };
    }

    /** Registers the settings routes (inside the /admin/settings prefix, routes/admin.php). */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('settings');
        Route::post('/storage', [self::class, 'updateStorage'])->name('settings.storage');
        Route::post('/storage/test', [self::class, 'testStorage'])->middleware('throttle:10,1')->name('settings.storage.test');
        Route::post('/maps', [self::class, 'updateMaps'])->name('settings.maps');
    }
}
