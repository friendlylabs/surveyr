<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\AppName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GeneralSettingsTest
 *
 * Admin › Settings › General (Admin\SettingsController@updateGeneral, AppName): the install's name, shown in pages and
 * emails over the .env's APP_NAME (empty goes back to it), saved with the audit log's retention.
 */
class GeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_saved_name_replaces_the_env_name_everywhere(): void
    {
        $this->withoutVite();
        $admin = User::factory()->admin()->create();
        $default = AppName::default();

        $this->actingAs($admin)->postJson(route('admin.settings.general'), ['app_name' => 'Field Surveys', 'audit_keep' => '365'])
            ->assertOk()->assertJsonPath('redirect', route('admin.settings', ['group' => 'general']));
        $this->assertSame('Field Surveys', config('app.name'));
        $this->assertSame('Field Surveys', config('mail.from.name'));
        $this->get(route('admin.settings'))->assertSee('<title>Settings | Field Surveys</title>', false);
        $this->assertSame(['from' => $default, 'to' => 'Field Surveys'], AuditLog::where('event', 'settings.updated')->sole()->properties['name']);

        // empty goes back to the .env's name
        $this->postJson(route('admin.settings.general'), ['app_name' => '', 'audit_keep' => '365'])->assertOk();
        $this->assertNull(AppName::saved());
        $this->assertSame($default, config('app.name'));

        $this->actingAs(User::factory()->role('member')->create())->postJson(route('admin.settings.general'), ['app_name' => 'Mine', 'audit_keep' => '365'])->assertForbidden();
    }
}
