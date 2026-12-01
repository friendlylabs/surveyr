<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\AppName;
use App\Support\AssetStorage;
use App\Support\Audit;
use App\Support\Connectors\GoogleSheets;
use App\Support\Copilot\CopilotSettings;
use App\Support\FileStorage;
use App\Support\MailSettings;
use App\Support\MapSettings;
use App\Support\Settings;
use App\Support\UploadLimits;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * SettingsController
 *
 * The install's settings (admin/settings). Storage, in three parts, each saved on its own. Uploads: where respondents'
 * files are kept (FileStorage), on this server, in Amazon S3 (or another S3-compatible store) or in Cloudflare R2, never
 * public. Public assets: where images used in forms are kept (AssetStorage), the same kinds of storage but public, with
 * the upload storage's keys or their own, and its public address. Limits: the largest file and the kinds of file
 * respondents may send, and the largest image in a form (UploadLimits). A storage's details are checked before they're
 * saved (for public assets, a file written and fetched back from its public address unsigned); saved secrets are never
 * shown again, and leaving one empty keeps it. Switching moves nothing: earlier files stay where they were uploaded.
 * Maps (MapSettings): the provider and style
 * every map uses (a key for those that need one, or the install's own tile server), and where place search goes;
 * checked on a live preview in the admin's browser before saving. Copilot (CopilotSettings): the AI model's address,
 * model and key, asked for an answer before they're saved, and which Copilot features are on.
 */
class SettingsController extends Controller
{
    /** The settings page, open on ?group= (the first group by default). */
    public function index(Request $request): View
    {
        // each group: its name, icon and the words its search also matches
        $this->groups = [
            'general' => [__('General'), 'sliders', __('audit log trail history retention keep days')],
            'storage' => [__('Storage'), 'hard-drive', __('files uploads s3 r2 bucket')],
            'notifications' => [__('Notifications'), 'bell', __('mail email smtp server sender from test')],
            'maps' => [__('Maps'), 'map', __('tiles location search provider')],
            'connectors' => [__('Connectors'), 'arrows-split-up-and-left', __('google sheets spreadsheet oauth client digest email integrations')],
            'copilot' => [__('Copilot'), 'sparkles', __('ai model assistant openai key chat creator builder')],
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

        // public assets: what's saved (with their own keys), secrets left out
        $this->assetDriver = AssetStorage::active();
        $this->assetSameKeys = AssetStorage::sameKeys();
        $this->assetUrl = AssetStorage::publicUrl();
        $this->assetStorages = [
            'local' => [__('This server'), __('Kept on this server and sent by the app.')],
            's3' => [__('Amazon S3'), __('A public S3 bucket, or any S3-compatible store through its endpoint.')],
            'r2' => [__('Cloudflare R2'), __('A public R2 bucket: turn on its r2.dev address or connect a domain.')],
        ];
        foreach (array_keys(AssetStorage::FIELDS) as $driver) {
            $details = AssetStorage::details($driver, false);
            $this->{'asset'.ucfirst($driver)} = array_diff_key($details, array_flip(FileStorage::SECRETS));
            $this->{'asset'.ucfirst($driver).'HasSecret'} = filled($details['secret'] ?? null);
        }

        // limits
        $this->maxMb = round(UploadLimits::maxKb() / 1024, 1);
        $this->assetMaxMb = round(UploadLimits::assetMaxKb() / 1024, 1);
        $this->fileGroups = collect(UploadLimits::GROUPS)->map(fn (array $group) => [__($group[0]), $group[1]])->all();
        $this->chosenGroups = UploadLimits::groups();
        $this->extraExtensions = implode(', ', UploadLimits::extra());

        $this->mailDriver = MailSettings::driver();
        $this->mailDetails = array_diff_key(MailSettings::details(), ['password' => true]);
        $this->mailHasPassword = filled(MailSettings::details()['password']);

        $this->appName = AppName::saved();
        $this->appNameDefault = AppName::default();
        $this->auditKeep = (string) (AuditLog::keepDays() ?? 'forever');
        $this->auditRetentions = self::auditRetentions();

        $this->googleClientId = Settings::get('google.client_id');
        $this->googleHasSecret = filled(Settings::get('google.client_secret'));
        $this->googleRedirect = GoogleSheets::redirectUri();

        $copilot = CopilotSettings::details();
        $this->copilotUrl = $copilot['url'];
        $this->copilotModel = $copilot['model'];
        $this->copilotHasKey = filled($copilot['key']);
        $this->copilotFeatures = CopilotSettings::features();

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

        Audit::record('settings.updated', properties: ['group' => 'storage', 'storage' => $driver], workspace: false);

        return $this->jsonSuccess(__('Storage saved. New uploads go to :storage.', ['storage' => $this->name($driver)]));
    }

    /** Saves the public asset storage, once it's checked to work: a file written and fetched back unsigned. */
    public function updateAssets(Request $request): JsonResponse
    {
        [$driver, $details, $sameKeys, $url] = $this->assets($request);
        if ($error = AssetStorage::test($driver, $details, $url)) {
            return $this->jsonError($error, 422);
        }

        if ($driver !== 'local') {
            // with the upload storage's keys, only what's this storage's own is kept
            $own = $sameKeys ? array_diff_key($details, array_flip(AssetStorage::SHARED)) + ['region' => $details['region'] ?? null] : $details;
            Settings::put("assets.{$driver}", array_filter($own, fn ($value) => $value !== null));
        }
        Settings::put('assets.driver', $driver);
        Settings::put('assets.same_keys', $sameKeys);
        Settings::put('assets.url', $driver === 'local' ? null : $url);
        AssetStorage::forget();

        Audit::record('settings.updated', properties: ['group' => 'public assets', 'storage' => $driver], workspace: false);

        return $this->jsonSuccess(__('Public assets saved. New images in forms go to :storage.', ['storage' => $this->name($driver)]));
    }

    /** Checks the public asset storage works with the details given, without saving them. */
    public function testAssets(Request $request): JsonResponse
    {
        [$driver, $details, , $url] = $this->assets($request);
        if ($error = AssetStorage::test($driver, $details, $url)) {
            return $this->jsonError($error, 422);
        }

        return $this->jsonSuccess($driver === 'local'
            ? __('This server sends the images itself; nothing to check.')
            : __('Works: a file was uploaded and fetched back from :url without signing.', ['url' => $url]));
    }

    /** Saves the limits: the largest file, the kinds of file respondents may send, and the largest image in a form. */
    public function updateLimits(Request $request): JsonResponse
    {
        $input = $request->validate([
            'max_mb' => ['required', 'numeric', 'min:0.1', 'max:'.(UploadLimits::CEILING_KB / 1024)],
            'asset_max_mb' => ['required', 'numeric', 'min:0.1', 'max:'.(UploadLimits::CEILING_KB / 1024)],
            'groups' => ['nullable', 'array'],
            'groups.*' => [Rule::in(array_keys(UploadLimits::GROUPS))],
            'extensions' => ['nullable', 'string', 'max:500'],
        ], [], ['max_mb' => __('largest file'), 'asset_max_mb' => __('largest image')]);

        Settings::put('uploads.max_kb', (int) round($input['max_mb'] * 1024));
        Settings::put('uploads.asset_max_kb', (int) round($input['asset_max_mb'] * 1024));
        Settings::put('uploads.groups', array_values($input['groups'] ?? []));
        Settings::put('uploads.extensions', UploadLimits::clean($input['extensions'] ?? ''));

        Audit::record('settings.updated', properties: ['group' => 'upload limits', 'max_mb' => $input['max_mb'], 'asset_max_mb' => $input['asset_max_mb']], workspace: false);

        return $this->jsonSuccess(__('Limits saved.'));
    }

    /**
     * The public asset storage asked for: its driver, details (secrets kept when left empty; the upload storage's keys
     * when same_keys), whether it shares the upload keys, and its public address (validated).
     *
     * @return array{0: string, 1: array<string, mixed>, 2: bool, 3: ?string}
     */
    private function assets(Request $request): array
    {
        $driver = $request->validate(['asset_driver' => ['required', Rule::in(AssetStorage::DRIVERS)]])['asset_driver'];
        if ($driver === 'local') {
            return [$driver, [], AssetStorage::sameKeys(), null];
        }

        $sameKeys = $request->boolean('asset_same_keys');
        if ($sameKeys && FileStorage::active() !== $driver) {
            throw ValidationException::withMessages(['asset_same_keys' => __('Private storage is kept elsewhere, so there are no :storage keys to share. Enter this storage\'s own keys.', ['storage' => $this->name($driver)])]);
        }
        $saved = AssetStorage::details($driver, false);
        $needsSecret = ! $sameKeys && blank($saved['secret'] ?? null);
        $prefix = "asset_{$driver}_";
        $rules = match ($driver) {
            's3' => [
                "{$prefix}key" => [$sameKeys ? 'nullable' : 'required', 'string', 'max:255'],
                "{$prefix}secret" => [$needsSecret ? 'required' : 'nullable', 'string', 'max:255'],
                "{$prefix}region" => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9-]+$/'],
                "{$prefix}bucket" => ['required', 'string', 'max:255'],
                "{$prefix}endpoint" => ['nullable', 'url:https,http', 'max:255'],
                "{$prefix}path_style" => ['nullable', 'boolean'],
            ],
            'r2' => [
                "{$prefix}account" => [$sameKeys ? 'nullable' : 'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9]*$/'],
                "{$prefix}key" => [$sameKeys ? 'nullable' : 'required', 'string', 'max:255'],
                "{$prefix}secret" => [$needsSecret ? 'required' : 'nullable', 'string', 'max:255'],
                "{$prefix}bucket" => ['required', 'string', 'max:255'],
            ],
        } + ['asset_url' => ['required', 'url:https', 'max:255']];
        $input = $request->validate($rules, ['asset_url.url' => __('The public address must start with https://.')], [
            "{$prefix}key" => __('access key'), "{$prefix}secret" => __('secret key'), "{$prefix}region" => __('region'), "{$prefix}bucket" => __('bucket'),
            "{$prefix}endpoint" => __('endpoint'), "{$prefix}account" => __('account ID'), 'asset_url' => __('public address'),
        ]);

        $details = [];
        foreach (AssetStorage::FIELDS[$driver] as $field) {
            $details[$field] = $input["{$prefix}{$field}"] ?? null;
        }
        if ($driver === 's3') {
            $details['path_style'] = $request->boolean("{$prefix}path_style");
        }
        $details['secret'] = filled($details['secret']) ? $details['secret'] : ($saved['secret'] ?? null);
        // with the upload storage's keys, its connection over what was typed (the bucket stays this one's)
        if ($sameKeys) {
            $shared = array_intersect_key(FileStorage::details($driver), array_flip(AssetStorage::SHARED));
            $details = array_merge($details, array_filter($shared, fn ($value) => $value !== null && $value !== ''));
            $details['region'] = $input["{$prefix}region"] ?? ($details['region'] ?? null);
        }

        return [$driver, $details, $sameKeys, rtrim($input['asset_url'], '/')];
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

        Audit::record('settings.updated', properties: ['group' => 'maps', 'provider' => $provider, 'search' => $input['map_search']], workspace: false);

        return $this->jsonSuccess(__('Maps saved. Every map now uses :provider.', ['provider' => $this->mapProviderName($provider)]));
    }

    /**
     * Saves General: the install's name (empty goes back to the .env's) and how long the audit trail is kept (older
     * entries are pruned on the hour).
     */
    public function updateGeneral(Request $request): JsonResponse
    {
        $input = $request->validate([
            'app_name' => ['nullable', 'string', 'max:'.AppName::MAX],
            'audit_keep' => ['required', Rule::in(array_keys(self::auditRetentions()))],
        ], [], ['app_name' => __('name')]);

        $name = trim((string) ($input['app_name'] ?? ''));
        $name = $name === '' || $name === AppName::default() ? null : $name;
        $days = $input['audit_keep'] === 'forever' ? null : (int) $input['audit_keep'];
        $changes = array_filter([
            'name' => AppName::saved() !== $name ? ['from' => AppName::saved() ?? AppName::default(), 'to' => $name ?? AppName::default()] : null,
            'keep_days' => AuditLog::keepDays() !== $days ? ['from' => AuditLog::keepDays() ?? 'forever', 'to' => $days ?? 'forever'] : null,
        ]);

        Settings::put('app.name', $name);
        // forever is stored as itself, so it isn't read back as the default
        Settings::put('audit.keep_days', $days ?? 'forever');
        AppName::apply();
        if ($changes) {
            Audit::record('settings.updated', properties: ['group' => 'general', ...$changes], workspace: false);
        }
        // the new name shows in the page's title and menu
        if (isset($changes['name'])) {
            $this->redirect = route('admin.settings', ['group' => 'general']);
        }

        return $this->jsonSuccess(__('General settings saved'));
    }

    /**
     * The audit trail's retention choices.
     *
     * @return array<string, string>
     */
    private static function auditRetentions(): array
    {
        return ['90' => __('90 days'), '365' => __('1 year'), '730' => __('2 years'), 'forever' => __('Forever')];
    }

    /**
     * Saves how email goes out. An SMTP server is checked first by sending the admin a test email; not sending at all
     * (the log) needs no check.
     */
    public function updateMail(Request $request): JsonResponse
    {
        [$driver, $details] = $this->mail($request);
        if ($driver === 'smtp' && ($error = MailSettings::test($details, $request->user()->email))) {
            return $this->jsonError(__('Couldn\'t send through this server: :error', ['error' => $error]), 422);
        }

        Settings::put('mail.smtp', $details);
        Settings::put('mail.driver', $driver);
        MailSettings::apply();
        Audit::record('settings.updated', properties: ['group' => 'notifications', 'driver' => $driver, 'host' => $details['host']], workspace: false);

        return $this->jsonSuccess($driver === 'smtp'
            ? __('Mail saved. A test email went to :email.', ['email' => $request->user()->email])
            : __('Mail saved. Emails are written to the log, not sent.'));
    }

    /** Sends the admin a test email with the details given, without saving them. */
    public function testMail(Request $request): JsonResponse
    {
        [, $details] = $this->mail($request, forceSmtp: true);
        if ($error = MailSettings::test($details, $request->user()->email)) {
            return $this->jsonError(__('Couldn\'t send through this server: :error', ['error' => $error]), 422);
        }

        return $this->jsonSuccess(__('Sent: check :email for the test email.', ['email' => $request->user()->email]));
    }

    /**
     * How email goes out, asked for: the driver and the SMTP details (validated when it's SMTP; an empty password keeps
     * the saved one).
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function mail(Request $request, bool $forceSmtp = false): array
    {
        $driver = $forceSmtp ? 'smtp' : $request->validate(['mail_driver' => ['required', Rule::in(MailSettings::DRIVERS)]])['mail_driver'];
        $saved = MailSettings::details();
        $smtp = $driver === 'smtp';
        $input = $request->validate([
            'mail_host' => [$smtp ? 'required' : 'nullable', 'string', 'max:255'],
            'mail_port' => [$smtp ? 'required' : 'nullable', 'integer', 'between:1,65535'],
            'mail_encryption' => [$smtp ? 'required' : 'nullable', Rule::in(MailSettings::ENCRYPTIONS)],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['required', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
        ], [], [
            'mail_host' => __('server'), 'mail_port' => __('port'), 'mail_from_address' => __('from address'),
        ]);

        return [$driver, [
            'host' => $input['mail_host'] ?? null,
            'port' => isset($input['mail_port']) ? (int) $input['mail_port'] : null,
            'encryption' => $input['mail_encryption'] ?? 'tls',
            'username' => $input['mail_username'] ?? null,
            // a username changed means a new account: its password isn't kept from the old one
            'password' => filled($input['mail_password'] ?? null) ? $input['mail_password']
                : (($input['mail_username'] ?? null) === $saved['username'] ? $saved['password'] : null),
            'from_address' => $input['mail_from_address'],
            'from_name' => $input['mail_from_name'] ?? null,
        ]];
    }

    /**
     * Saves the Google app the Google Sheets connector signs in with: its client id and secret (the secret kept when
     * left empty). Clearing the client id turns Google off.
     */
    public function updateGoogle(Request $request): JsonResponse
    {
        $hasSecret = filled(Settings::get('google.client_secret'));
        $input = $request->validate([
            'google_client_id' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
            'google_client_secret' => [$hasSecret ? 'nullable' : 'required_with:google_client_id', 'nullable', 'string', 'max:255'],
        ], [], ['google_client_id' => __('client ID'), 'google_client_secret' => __('client secret')]);

        if (blank($input['google_client_id'] ?? null)) {
            Settings::put('google.client_id', null);
            Settings::put('google.client_secret', null);

            Audit::record('settings.updated', properties: ['group' => 'connectors', 'google_sheets' => 'off'], workspace: false);

            return $this->jsonSuccess(__('Google Sheets is off. Spreadsheets already connected stop being updated.'));
        }

        Settings::put('google.client_id', $input['google_client_id']);
        if (filled($input['google_client_secret'] ?? null)) {
            Settings::put('google.client_secret', $input['google_client_secret']);
        }

        Audit::record('settings.updated', properties: ['group' => 'connectors', 'google_sheets' => 'on'], workspace: false);

        return $this->jsonSuccess(__('Google Sheets saved. Admins can connect spreadsheets under Integrations › Connectors.'));
    }

    /**
     * Saves the model Copilot uses (address, model, key; the key kept when left empty) and which features are on, once
     * the service answers with those details. A feature switched on needs a model; with no model, Copilot is off.
     */
    public function updateCopilot(Request $request): JsonResponse
    {
        $details = $this->copilot($request);
        $features = array_values(array_intersect(CopilotSettings::FEATURES, (array) $request->input('copilot_features', [])));

        if (filled($details['model']) && ($error = CopilotSettings::test($details))) {
            return $this->jsonError(__('The model didn\'t answer: :error', ['error' => $error]), 422);
        }

        Settings::put('copilot.url', $details['url'] === CopilotSettings::DEFAULT_URL ? null : $details['url']);
        Settings::put('copilot.model', $details['model']);
        Settings::put('copilot.key', $details['key']);
        Settings::put('copilot.features', filled($details['model']) ? $features : []);
        Audit::record('settings.updated', properties: ['group' => 'copilot', 'url' => $details['url'], 'model' => $details['model'], 'features' => $features], workspace: false);

        return $this->jsonSuccess(filled($details['model']) ? __('Copilot saved. The model answered.') : __('Copilot is off.'));
    }

    /** Asks the model for a one-word answer with the details given, without saving them. */
    public function testCopilot(Request $request): JsonResponse
    {
        $details = $this->copilot($request, requireModel: true);
        if ($error = CopilotSettings::test($details)) {
            return $this->jsonError(__('The model didn\'t answer: :error', ['error' => $error]), 422);
        }

        return $this->jsonSuccess(__('The model answered.'));
    }

    /**
     * The model's details, asked for: its address (the default when empty), model and key (an empty key keeps the
     * saved one, unless the address changed: a key belongs to its service).
     *
     * @return array{url: string, model: ?string, key: ?string}
     */
    private function copilot(Request $request, bool $requireModel = false): array
    {
        $input = $request->validate([
            'copilot_url' => ['nullable', 'url:http,https', 'max:500'],
            // a feature switched on needs a model to run on
            'copilot_model' => [$requireModel ? 'required' : 'required_with:copilot_features', 'nullable', 'string', 'max:150'],
            'copilot_key' => ['nullable', 'string', 'max:500'],
            'copilot_features' => ['nullable', 'array'],
            'copilot_features.*' => [Rule::in(CopilotSettings::FEATURES)],
        ], [
            'copilot_model.required_with' => __('Enter a model to turn on a Copilot feature.'),
        ], ['copilot_url' => __('address'), 'copilot_model' => __('model'), 'copilot_key' => __('key')]);

        $saved = CopilotSettings::details();
        $url = rtrim(trim((string) ($input['copilot_url'] ?? '')), '/') ?: CopilotSettings::DEFAULT_URL;

        return [
            'url' => $url,
            'model' => filled($input['copilot_model'] ?? null) ? trim($input['copilot_model']) : null,
            'key' => filled($input['copilot_key'] ?? null) ? $input['copilot_key'] : ($url === $saved['url'] ? $saved['key'] : null),
        ];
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
        Route::post('/assets', [self::class, 'updateAssets'])->name('settings.assets');
        Route::post('/assets/test', [self::class, 'testAssets'])->middleware('throttle:10,1')->name('settings.assets.test');
        Route::post('/limits', [self::class, 'updateLimits'])->name('settings.limits');
        Route::post('/maps', [self::class, 'updateMaps'])->name('settings.maps');
        Route::post('/google', [self::class, 'updateGoogle'])->name('settings.google');
        Route::post('/general', [self::class, 'updateGeneral'])->name('settings.general');
        Route::post('/copilot', [self::class, 'updateCopilot'])->middleware('throttle:10,1')->name('settings.copilot');
        Route::post('/copilot/test', [self::class, 'testCopilot'])->middleware('throttle:10,1')->name('settings.copilot.test');
        Route::post('/mail', [self::class, 'updateMail'])->middleware('throttle:10,1')->name('settings.mail');
        Route::post('/mail/test', [self::class, 'testMail'])->middleware('throttle:10,1')->name('settings.mail.test');
    }
}
