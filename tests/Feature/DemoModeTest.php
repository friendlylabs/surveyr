<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AppName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DemoModeTest
 *
 * A demo install (surveyr.demo, SURVEYR_DEMO; PreventChangesInDemo): Admin › Settings and Users open, with their save
 * buttons disabled, but nothing in them can be changed; nor can the shared account's profile, password, two-factor,
 * passkeys or sessions.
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
            ->assertForbidden()->assertJsonPath('message', __('This can\'t be changed on the demo.'));
        $this->actingAs($admin)->postJson(route('admin.settings.mail.test'), [])->assertForbidden();
        $this->assertSame(AppName::default(), config('app.name'));
    }

    public function test_settings_save_as_usual_outside_the_demo(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('admin.settings.general'), ['app_name' => 'Field Surveys', 'audit_keep' => '365'])
            ->assertOk();
    }

    public function test_users_cant_be_added_changed_or_disabled(): void
    {
        $this->withoutVite();
        config(['surveyr.demo' => true]);
        $admin = User::factory()->admin()->create();
        $other = User::factory()->create();

        $this->actingAs($admin)->get(route('admin.users'))->assertOk()
            ->assertSee(__('This is a demo: users can be looked at but not added or changed.'))
            ->assertSee('<button type="submit" class="pc-btn pc-btn-primary" disabled>'.__('Add user'), false);

        $this->postJson(route('admin.users.store'), ['name' => 'Visitor', 'email' => 'visitor@example.com'])->assertForbidden();
        $this->postJson(route('admin.users.disable', $other))->assertForbidden();
        $this->postJson(route('admin.users.update', $admin), ['name' => 'Taken over', 'email' => $admin->email])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'visitor@example.com']);
        $this->assertFalse($other->fresh()->isDisabled());
    }

    public function test_the_shared_account_cant_be_changed(): void
    {
        $this->withoutVite();
        config(['surveyr.demo' => true]);
        $user = User::factory()->create(['name' => 'Demo', 'email' => 'demo@example.com']);
        $password = $user->password;

        $this->actingAs($user)->get(route('profile'))->assertOk()
            ->assertSee(__('This is a demo: the account can be looked at but not changed.'))
            ->assertSee('<button type="submit" class="pc-btn pc-btn-primary" disabled>'.__('Save changes'), false)
            ->assertSee('<button type="submit" class="pc-btn pc-btn-primary" disabled>'.__('Update password'), false);

        $this->postJson(route('profile.password'), ['current_password' => 'password', 'password' => 'Taken-over-1!', 'password_confirmation' => 'Taken-over-1!'])
            ->assertForbidden();
        $this->withSession(['auth.password_confirmed_at' => time()])->postJson(route('profile.two-factor.enable'))->assertForbidden();
        $this->withSession(['auth.password_confirmed_at' => time()])->postJson(route('profile.sessions.destroy-others'))->assertForbidden();

        $this->postJson(route('profile.update'), ['name' => 'Visitor', 'email' => 'mine@example.com'])->assertForbidden();
        $user->refresh();
        $this->assertSame('Demo', $user->name);
        $this->assertSame('demo@example.com', $user->email);
        $this->assertSame($password, $user->password);
        $this->assertNull($user->two_factor_secret);
    }
}
