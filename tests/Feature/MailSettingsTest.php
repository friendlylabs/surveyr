<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MailSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * MailSettingsTest
 *
 * Admin › Settings › Notifications (Admin\SettingsController, MailSettings): admins send email through an SMTP server (checked
 * with a test email to them before it's saved; the password kept encrypted and never shown back) or not at all, and
 * the mail config follows what's saved.
 */
class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create(['email' => 'admin@example.org']);
    }

    /** An SMTP server's fields. */
    private function smtp(array $overrides = []): array
    {
        return $overrides + [
            'mail_driver' => 'smtp', 'mail_host' => 'smtp.example.org', 'mail_port' => 587, 'mail_encryption' => 'tls',
            'mail_username' => 'surveys', 'mail_password' => 'mail-secret', 'mail_from_address' => 'surveys@example.org', 'mail_from_name' => 'Surveys',
        ];
    }

    public function test_a_server_that_takes_the_test_email_is_saved_and_used(): void
    {
        $sent = [];
        MailSettings::fake(function (array $details, string $to) use (&$sent) {
            $sent[] = [$details['host'], $to];

            return null;
        });

        $this->actingAs($this->admin)->postJson(route('admin.settings.mail'), $this->smtp())->assertOk();

        $this->assertSame([['smtp.example.org', 'admin@example.org']], $sent);
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.example.org', config('mail.mailers.smtp.host'));
        $this->assertTrue(config('mail.mailers.smtp.require_tls'));
        $this->assertSame('surveys@example.org', config('mail.from.address'));

        // the password stays encrypted and is never shown back; left empty, it's kept
        $this->get(route('admin.settings', ['group' => 'notifications']))->assertOk()->assertSee('smtp.example.org')->assertDontSee('mail-secret');
        $this->postJson(route('admin.settings.mail'), $this->smtp(['mail_password' => '']))->assertOk();
        Settings::forget();
        $this->assertSame('mail-secret', MailSettings::details()['password']);
    }

    public function test_a_server_that_refuses_is_not_saved(): void
    {
        MailSettings::fake(fn () => '535 Authentication failed');

        $this->actingAs($this->admin)->postJson(route('admin.settings.mail'), $this->smtp())
            ->assertUnprocessable()->assertJsonPath('message', __('Couldn\'t send through this server: :error', ['error' => '535 Authentication failed']));
        $this->assertFalse(MailSettings::saved());

        $this->postJson(route('admin.settings.mail.test'), $this->smtp())->assertUnprocessable();
    }

    public function test_mail_can_be_turned_off_and_only_admins_change_it(): void
    {
        $this->actingAs(User::factory()->role('member')->create())->postJson(route('admin.settings.mail'), ['mail_driver' => 'log'])->assertForbidden();

        $this->actingAs($this->admin)->postJson(route('admin.settings.mail'), ['mail_driver' => 'log', 'mail_from_address' => 'surveys@example.org'])->assertOk();
        $this->assertSame('log', config('mail.default'));
    }
}
