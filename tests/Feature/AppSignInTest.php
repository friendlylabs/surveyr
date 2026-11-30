<?php

namespace Tests\Feature;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Api\Abilities;
use App\Support\Api\AppSignIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * AppSignInTest
 *
 * The Collect app signing in on a device (Api\V2\SignInController): with an email and password, plus a two-factor or
 * recovery code when the person uses two-factor, or with a QR code from Profile › Collect app (AppDevicesController),
 * which works once; each device gets its own app token, listed on the profile and signed out from there or the app.
 */
class AppSignInTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $workspace = Workspace::factory()->create();
        $this->user = User::factory()->create(['email' => 'jane@example.com', 'password' => 'secret-password']);
        $workspace->addMember($this->user);
        $this->user->switchWorkspace($workspace);
    }

    /** Signing in with a password, as the app does. */
    private function signIn(array $data = []): TestResponse
    {
        return $this->postJson(route('api.v2.auth.password'), $data + ['email' => 'jane@example.com', 'password' => 'secret-password', 'device_name' => 'Pixel 8']);
    }

    public function test_the_app_signs_in_with_a_password_and_gets_a_device_token(): void
    {
        $this->signIn(['password' => 'wrong'])->assertJsonValidationErrors('email');

        $token = $this->signIn()->assertCreated()->assertJsonPath('data.user.id', $this->user->hash)->json('data.token');
        $this->assertStringStartsWith('surveyr_', $token);

        $made = PersonalAccessToken::sole();
        $this->assertSame([PersonalAccessToken::KIND_APP, 'Pixel 8'], [$made->kind, $made->name]);
        $this->assertSame(AppSignIn::ABILITIES, $made->abilities);
        $this->assertFalse($made->can(Abilities::RESPONSES_READ));

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('api.v2.me'))->assertOk()->assertJsonPath('data.token.name', 'Pixel 8');
    }

    public function test_two_factor_asks_for_the_code_and_takes_a_recovery_code_once(): void
    {
        $secret = (new Google2FA)->generateSecretKey();
        $this->user->forceFill([
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-one', 'recovery-code-two'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->signIn()->assertUnprocessable()->assertJsonPath('two_factor', true);
        $this->signIn(['code' => '000000'])->assertJsonValidationErrors('code');
        $this->signIn(['code' => (new Google2FA)->getCurrentOtp($secret)])->assertCreated();

        $this->signIn(['recovery_code' => 'recovery-code-one'])->assertCreated();
        $this->signIn(['recovery_code' => 'recovery-code-one'])->assertJsonValidationErrors('code');
        $this->assertSame(2, PersonalAccessToken::count());
    }

    public function test_a_disabled_account_cant_sign_in(): void
    {
        $this->user->forceFill(['disabled_at' => now()])->save();

        $this->signIn()->assertForbidden();
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_a_code_from_the_profile_signs_the_app_in_once(): void
    {
        $this->actingAs($this->user)->postJson(route('profile.devices.code'))->assertStatus(423);

        $reply = $this->withSession(['auth.password_confirmed_at' => time()])->postJson(route('profile.devices.code'))->assertOk();
        $this->assertStringContainsString('<svg', $reply->json('qr'));
        parse_str(parse_url($reply->json('link'), PHP_URL_QUERY), $link);
        $this->assertSame(url('/api/v2'), $link['server']);

        $this->app['auth']->forgetGuards();
        $this->postJson(route('api.v2.auth.code'), ['code' => $link['code'], 'device_name' => 'Field tablet'])->assertCreated();
        $this->postJson(route('api.v2.auth.code'), ['code' => $link['code'], 'device_name' => 'Another'])->assertJsonValidationErrors('code');

        // codes stop working after a few minutes
        $late = AppSignIn::code($this->user);
        $this->travel(AppSignIn::CODE_MINUTES + 1)->minutes();
        $this->postJson(route('api.v2.auth.code'), ['code' => $late, 'device_name' => 'Late'])->assertJsonValidationErrors('code');
    }

    public function test_devices_are_listed_apart_from_tokens_and_signed_out(): void
    {
        $device = AppSignIn::issue($this->user, 'Pixel 8');
        $this->user->createToken('Reporting script', [Abilities::FORMS_READ]);

        $this->actingAs($this->user)->get(route('profile'))->assertOk()
            ->assertSeeInOrder(['Sessions', 'Pixel 8', 'Passkeys'])->assertDontSee('Reporting script')
            ->assertSee('data-device-id="'.$device->accessToken->hash.'"', false);

        // a device is signed out from the profile; the person's other tokens stay
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->postJson(route('profile.devices.destroy', $device->accessToken->hash))->assertOk();
        $this->assertModelMissing($device->accessToken);
        $this->assertSame(1, PersonalAccessToken::count());
    }

    public function test_the_app_signs_itself_out(): void
    {
        $token = $this->signIn()->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson(route('api.v2.auth.sign-out'))->assertOk();
        $this->assertSame(0, PersonalAccessToken::count());
    }
}
