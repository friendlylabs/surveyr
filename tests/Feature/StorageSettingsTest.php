<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\AssetStorage;
use App\Support\FileStorage;
use App\Support\Settings;
use App\Support\UploadLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * StorageSettingsTest
 *
 * Admin › Settings › Storage (Admin\SettingsController): admins pick where uploads are kept (this server, Amazon S3 or
 * Cloudflare R2) and enter its details, which are checked before they're saved, kept encrypted, and whose secret is
 * never shown back (left empty, it's kept).
 */
class StorageSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create();
    }

    private function s3(array $overrides = []): array
    {
        return $overrides + ['driver' => 's3', 's3_key' => 'AKIAEXAMPLE', 's3_secret' => 'top-secret', 's3_bucket' => 'surveys', 's3_region' => 'eu-west-1'];
    }

    public function test_only_admins_reach_the_settings(): void
    {
        $member = User::factory()->create();
        $this->actingAs($member)->get(route('admin.settings'))->assertForbidden();
        $this->postJson(route('admin.settings.storage'), ['driver' => 'local'])->assertForbidden();

        $this->actingAs($this->admin)->get(route('admin.settings'))->assertOk()->assertSee(__('Storage'))->assertSee(__('Cloudflare R2'));
    }

    public function test_the_settings_open_on_the_group_asked_for(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('admin.settings'))->assertViewHas('group', 'general')
            ->assertSee('data-pc-tab-panel="general" data-pc-open="true"', false)
            ->assertSee('data-pc-tab-panel="maps" data-pc-open="false"', false);
        $this->get(route('admin.settings', ['group' => 'maps']))->assertViewHas('group', 'maps')
            ->assertSee('data-pc-tab-panel="maps" data-pc-open="true"', false);
        $this->get(route('admin.settings', ['group' => 'nope']))->assertViewHas('group', 'general');
    }

    public function test_a_storage_that_works_is_saved_and_new_uploads_go_there(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.settings.storage'), $this->s3())->assertOk()->assertJsonPath('success', true);

        Settings::forget();
        $this->assertSame('s3', FileStorage::active());
        $this->assertSame(['key' => 'AKIAEXAMPLE', 'secret' => 'top-secret', 'region' => 'eu-west-1', 'bucket' => 'surveys', 'endpoint' => null, 'path_style' => false], Settings::get('storage.s3'));
        $config = FileStorage::config('s3');
        $this->assertSame(['s3', 'surveys', 'eu-west-1'], [$config['driver'], $config['bucket'], $config['region']]);

        // kept encrypted
        $this->assertStringNotContainsString('top-secret', Setting::where('key', 'storage.s3')->first()->getRawOriginal('value'));
    }

    public function test_r2_points_at_the_accounts_endpoint(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.settings.storage'), [
            'driver' => 'r2', 'r2_account' => 'abc123', 'r2_key' => 'key', 'r2_secret' => 'secret', 'r2_bucket' => 'surveys',
        ])->assertOk();

        Settings::forget();
        $this->assertSame('r2', FileStorage::active());
        $config = FileStorage::config('r2');
        $this->assertSame(['https://abc123.r2.cloudflarestorage.com', 'auto', 'surveys'], [$config['endpoint'], $config['region'], $config['bucket']]);
    }

    public function test_a_storage_that_doesnt_work_is_not_saved(): void
    {
        FileStorage::fake(fn () => 'The specified bucket does not exist');

        $this->actingAs($this->admin)->postJson(route('admin.settings.storage'), $this->s3())
            ->assertStatus(422)->assertJsonPath('message', __('Couldn\'t use this storage: :error', ['error' => 'The specified bucket does not exist']));

        Settings::forget();
        $this->assertSame('local', FileStorage::active());
        $this->assertNull(Settings::get('storage.s3'));
    }

    public function test_test_connection_checks_without_saving(): void
    {
        $tried = null;
        FileStorage::fake(function (string $driver, array $details) use (&$tried) {
            $tried = [$driver, $details['bucket']];

            return null;
        });

        $this->actingAs($this->admin)->postJson(route('admin.settings.storage.test'), $this->s3())->assertOk()->assertJsonPath('success', true);

        $this->assertSame(['s3', 'surveys'], $tried);
        Settings::forget();
        $this->assertSame('local', FileStorage::active());
    }

    public function test_the_details_each_storage_needs_are_required(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.settings.storage'), ['driver' => 's3'])
            ->assertStatus(422)->assertJsonValidationErrors(['s3_key', 's3_secret', 's3_bucket']);
        $this->postJson(route('admin.settings.storage'), ['driver' => 'r2', 'r2_account' => 'not/valid'])
            ->assertStatus(422)->assertJsonValidationErrors(['r2_account', 'r2_key', 'r2_secret', 'r2_bucket']);
        $this->postJson(route('admin.settings.storage'), ['driver' => 'dropbox'])->assertStatus(422)->assertJsonValidationErrors('driver');
    }

    public function test_the_saved_secret_is_never_shown_and_is_kept_when_left_empty(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.settings.storage'), $this->s3())->assertOk();

        $this->get(route('admin.settings'))->assertOk()->assertDontSee('top-secret')->assertSee('AKIAEXAMPLE')->assertSee(__('Saved. Leave empty to keep it.'));

        $this->postJson(route('admin.settings.storage'), $this->s3(['s3_secret' => '', 's3_bucket' => 'renamed']))->assertOk();
        Settings::forget();
        $this->assertSame(['top-secret', 'renamed'], [Settings::get('storage.s3')['secret'], Settings::get('storage.s3')['bucket']]);
    }

    public function test_switching_back_to_this_server_keeps_the_other_storages_details(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.settings.storage'), $this->s3())->assertOk();
        $this->postJson(route('admin.settings.storage'), ['driver' => 'local'])->assertOk();

        Settings::forget();
        $this->assertSame('local', FileStorage::active());
        $this->assertSame('surveys', Settings::get('storage.s3')['bucket']);
    }

    /** Public assets in R2 with the given fields, the public check's fetch answered with $answer. */
    private function saveAssets(array $fields, $answer = null): TestResponse
    {
        // a fresh fake each time: an earlier one would answer first
        Http::swap(new Factory);
        Http::fake(['assets.example.org/*' => $answer ?? fn ($request) => Http::response(
            AssetStorage::disk('r2')->get(basename(parse_url($request->url(), PHP_URL_PATH))) ?? '', 200
        )]);

        return $this->actingAs($this->admin)->postJson(route('admin.settings.assets'), $fields + [
            'asset_driver' => 'r2', 'asset_r2_bucket' => 'forms-public', 'asset_url' => 'https://assets.example.org/',
        ]);
    }

    public function test_public_assets_go_to_a_public_bucket_with_the_upload_keys_or_their_own(): void
    {
        // the upload storage's keys can be shared only when uploads are kept in the same kind of storage
        $this->saveAssets(['asset_same_keys' => 1])->assertStatus(422)->assertJsonValidationErrors('asset_same_keys');

        $this->actingAs($this->admin)->postJson(route('admin.settings.storage'), [
            'driver' => 'r2', 'r2_account' => 'abc123', 'r2_key' => 'upload-key', 'r2_secret' => 'upload-secret', 'r2_bucket' => 'private',
        ])->assertOk();
        $this->saveAssets(['asset_same_keys' => 1])->assertOk()->assertJsonPath('success', true);

        Settings::forget();
        $this->assertSame(['r2', true, 'https://assets.example.org'], [AssetStorage::active(), AssetStorage::sameKeys(), AssetStorage::publicUrl()]);
        // only its own bucket is kept; the connection comes from Uploads
        $this->assertSame(['bucket' => 'forms-public'], Settings::get('assets.r2'));
        $config = AssetStorage::config('r2');
        $this->assertSame(['forms-public', 'upload-key', 'https://abc123.r2.cloudflarestorage.com'], [$config['bucket'], $config['key'], $config['endpoint']]);
        $this->assertSame('https://assets.example.org/forms/a/logo.png', AssetStorage::url('r2', 'forms/a/logo.png'));

        // its own keys: required, kept encrypted, the secret never shown back and kept when left empty
        $this->saveAssets([])->assertStatus(422)->assertJsonValidationErrors(['asset_r2_account', 'asset_r2_key', 'asset_r2_secret']);
        $this->saveAssets(['asset_r2_account' => 'def456', 'asset_r2_key' => 'own-key', 'asset_r2_secret' => 'own-secret'])->assertOk();
        $this->assertStringNotContainsString('own-secret', Setting::where('key', 'assets.r2')->first()->getRawOriginal('value'));
        $this->get(route('admin.settings'))->assertOk()->assertDontSee('own-secret')->assertSee('own-key');
        $this->saveAssets(['asset_r2_account' => 'def456', 'asset_r2_key' => 'own-key'])->assertOk();
        Settings::forget();
        $this->assertSame('own-secret', AssetStorage::details('r2')['secret']);
    }

    public function test_the_public_check_says_exactly_what_went_wrong_and_saves_nothing_then(): void
    {
        $own = ['asset_r2_account' => 'def456', 'asset_r2_key' => 'own-key', 'asset_r2_secret' => 'own-secret'];
        $cases = [
            [Http::response('Access denied', 403), "isn't public"],
            [Http::response('Not found', 404), 'returned 404'],
            [Http::response('<html>a website</html>', 200), 'something else than the file uploaded'],
            [Http::response('', 301, ['Location' => 'https://elsewhere.example.org']), 'redirects (301)'],
            [fn () => throw new ConnectionException('Could not resolve host: assets.example.org'), "didn't answer"],
        ];
        foreach ($cases as [$answer, $says]) {
            $this->saveAssets($own, $answer)->assertStatus(422)->assertJsonPath('message', fn (string $message) => str_contains($message, $says));
        }
        Settings::forget();
        $this->assertSame('local', AssetStorage::active());

        // the test route checks without saving; this server needs no check
        $this->actingAs($this->admin)->postJson(route('admin.settings.assets.test'), $own + ['asset_driver' => 'r2', 'asset_r2_bucket' => 'b', 'asset_url' => 'http://insecure.example.org'])
            ->assertJsonValidationErrors('asset_url');
        $this->actingAs($this->admin)->postJson(route('admin.settings.assets.test'), ['asset_driver' => 'local'])->assertOk();
    }

    public function test_the_limits_are_saved_and_never_let_in_a_file_that_could_run(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.settings.limits'), [
            'max_mb' => 10, 'asset_max_mb' => 2.5, 'groups' => ['images', 'audio'], 'extensions' => '.KML, gpx exe html  kml',
        ])->assertOk();

        Settings::forget();
        $this->assertSame([10240, 2560], [UploadLimits::maxKb(), UploadLimits::assetMaxKb()]);
        $this->assertSame(['images', 'audio'], UploadLimits::groups());
        $this->assertSame(['kml', 'gpx'], UploadLimits::extra());
        $extensions = UploadLimits::extensions();
        $this->assertContains('jpg', $extensions);
        $this->assertContains('kml', $extensions);
        $this->assertNotContains('pdf', $extensions);
        $this->assertNotContains('exe', $extensions);
        $this->assertNotContains('html', $extensions);

        $this->postJson(route('admin.settings.limits'), ['max_mb' => 0, 'asset_max_mb' => 1, 'groups' => ['scripts']])
            ->assertJsonValidationErrors(['max_mb', 'groups.0']);
    }
}
