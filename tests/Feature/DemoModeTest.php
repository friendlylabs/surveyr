<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AppName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DemoModeTest
 *
 * A demo install (surveyr.demo, SURVEYR_DEMO; PreventChangesInDemo): Admin › Settings opens, with its save buttons
 * disabled, but nothing in it can be saved or tested.
 */
class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_open_with_the_save_buttons_disabled(): void
    {
        $this->withoutVite();
        config(['surveyr.demo' => true]);

        $page = $this->actingAs(User::factory()->admin()->create())->get(route('admin.settings'))
            ->assertOk()
            ->assertSee(__('This is a demo: settings can be looked at but not saved.'))
            ->getContent();

        // every group's save button is disabled
        preg_match_all('/<button type="submit" class="pc-btn pc-btn-primary"( disabled)?>Save/', $page, $saves);
        $this->assertNotEmpty($saves[0]);
        $this->assertNotContains('', $saves[1]);
    }

    public function test_settings_cant_be_saved_or_tested(): void
    {
        config(['surveyr.demo' => true]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson(route('admin.settings.general'), ['app_name' => 'Taken over', 'audit_keep' => '365'])
            ->assertForbidden()->assertJsonPath('message', __('Settings can\'t be changed on the demo.'));
        $this->actingAs($admin)->postJson(route('admin.settings.mail.test'), [])->assertForbidden();
        $this->assertSame(AppName::default(), config('app.name'));
    }

    public function test_settings_save_as_usual_outside_the_demo(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('admin.settings.general'), ['app_name' => 'Field Surveys', 'audit_keep' => '365'])
            ->assertOk();
    }
}
