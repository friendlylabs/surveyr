<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;

/**
 * AuditSecurityEvents
 *
 * Writes the framework's sign-in and account security events to the audit trail (Audit), filed under the install
 * rather than a workspace: signing in (and a remembered sign-in coming back), failed tries and lockouts, signing out,
 * password resets, two-factor turned on or off, new recovery codes, passkeys added and removed.
 */
class AuditSecurityEvents
{
    /** A sign-in, or a remembered one coming back. */
    public function signedIn(Login $event): void
    {
        Audit::record('auth.signed_in', $event->user, array_filter(['remembered' => $event->remember ?: null]), workspace: false, actor: $event->user);
    }

    /** A wrong email or password; the person, when the email is theirs. */
    public function failed(Failed $event): void
    {
        $user = $event->user ?? User::where('email', $event->credentials['email'] ?? null)->first();
        Audit::record('auth.sign_in_failed', $user, ['email' => $event->credentials['email'] ?? null], workspace: false, actor: $user);
    }

    /** Too many tries: sign-ins paused for a while. */
    public function lockedOut(Lockout $event): void
    {
        $email = $event->request->input('email');
        $user = $email ? User::where('email', $email)->first() : null;
        Audit::record('auth.locked_out', $user, ['email' => $email], workspace: false, actor: $user);
    }

    /** Signed out. */
    public function signedOut(Logout $event): void
    {
        if ($event->user) {
            Audit::record('auth.signed_out', $event->user, workspace: false, actor: $event->user);
        }
    }

    /** A password set again through a reset link. */
    public function passwordReset(PasswordReset $event): void
    {
        Audit::record('auth.password_reset', $event->user, workspace: false, actor: $event->user);
    }

    /** Two-factor turned on (confirmed with a code). */
    public function twoFactorEnabled(TwoFactorAuthenticationConfirmed $event): void
    {
        Audit::record('account.two_factor_enabled', $event->user, workspace: false, actor: $event->user);
    }

    /** Two-factor turned off. */
    public function twoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        Audit::record('account.two_factor_disabled', $event->user, workspace: false, actor: $event->user);
    }

    /** New recovery codes, replacing the old ones. */
    public function recoveryCodes(RecoveryCodesGenerated $event): void
    {
        Audit::record('account.recovery_codes_regenerated', $event->user, workspace: false, actor: $event->user);
    }

    /** A passkey added. */
    public function passkeyAdded(PasskeyRegistered $event): void
    {
        Audit::record('account.passkey_added', $event->user, ['passkey' => $event->passkey->name], workspace: false, actor: $event->user);
    }

    /** A passkey removed. */
    public function passkeyRemoved(PasskeyDeleted $event): void
    {
        Audit::record('account.passkey_removed', $event->user, ['passkey' => $event->passkey->name], workspace: false, actor: $event->user);
    }

    /**
     * Register the listeners for the subscriber.
     *
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'signedIn',
            Failed::class => 'failed',
            Lockout::class => 'lockedOut',
            Logout::class => 'signedOut',
            PasswordReset::class => 'passwordReset',
            TwoFactorAuthenticationConfirmed::class => 'twoFactorEnabled',
            TwoFactorAuthenticationDisabled::class => 'twoFactorDisabled',
            RecoveryCodesGenerated::class => 'recoveryCodes',
            PasskeyRegistered::class => 'passkeyAdded',
            PasskeyDeleted::class => 'passkeyRemoved',
        ];
    }
}
