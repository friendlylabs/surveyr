<?php

namespace App\Support;

/**
 * AuditEvents
 *
 * The events the audit trail records (Audit::record), each with its kind (security, admin or data) and how it reads.
 * Event names are dotted, subject first: auth.signed_in, form.archived.
 */
class AuditEvents
{
    /** The kinds, with how they read. */
    public static function categories(): array
    {
        return ['security' => __('Security'), 'admin' => __('Admin'), 'data' => __('Data')];
    }

    /**
     * Every event: [kind, how it reads].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function all(): array
    {
        return [
            // security
            'auth.signed_in' => ['security', __('Signed in')],
            'auth.sign_in_failed' => ['security', __('Sign-in failed')],
            'auth.signed_out' => ['security', __('Signed out')],
            'auth.locked_out' => ['security', __('Locked out after too many tries')],
            'auth.password_reset' => ['security', __('Reset their password')],
            'account.password_changed' => ['security', __('Changed their password')],
            'account.email_changed' => ['security', __('Changed their email')],
            'account.two_factor_enabled' => ['security', __('Turned on two-factor')],
            'account.two_factor_disabled' => ['security', __('Turned off two-factor')],
            'account.recovery_codes_regenerated' => ['security', __('Made new recovery codes')],
            'account.passkey_added' => ['security', __('Added a passkey')],
            'account.passkey_removed' => ['security', __('Removed a passkey')],
            'account.sessions_ended' => ['security', __('Logged out other sessions')],
            'device.signed_in' => ['security', __('Signed the Collect app in')],
            'device.signed_out' => ['security', __('Signed the Collect app out')],
            'key.created' => ['security', __('Made an API key')],
            'key.updated' => ['security', __('Changed an API key')],
            'key.rotated' => ['security', __('Rotated an API key')],
            'key.revoked' => ['security', __('Revoked an API key')],

            // admin
            'settings.updated' => ['admin', __('Changed settings')],
            'user.created' => ['admin', __('Added a user')],
            'user.updated' => ['admin', __('Changed a user')],
            'user.disabled' => ['admin', __('Disabled a user')],
            'user.enabled' => ['admin', __('Enabled a user')],
            'user.password_link_sent' => ['admin', __('Sent a password link')],
            'space.created' => ['admin', __('Made a space')],
            'space.updated' => ['admin', __('Changed a space')],
            'space.deleted' => ['admin', __('Deleted a space')],
            'space.member_added' => ['admin', __('Added someone to a space')],
            'space.member_updated' => ['admin', __('Changed someone\'s space role')],
            'space.member_removed' => ['admin', __('Removed someone from a space')],
            'flag_group.created' => ['admin', __('Made a flag group')],
            'flag_group.updated' => ['admin', __('Changed a flag group')],
            'flag_group.deleted' => ['admin', __('Deleted a flag group')],
            'connector.created' => ['admin', __('Set up a connector')],
            'connector.updated' => ['admin', __('Changed a connector')],
            'connector.connected' => ['admin', __('Connected a Google account')],
            'connector.deleted' => ['admin', __('Removed a connector')],

            // data
            'form.created' => ['data', __('Made a form')],
            'form.design_changed' => ['data', __('Changed a form\'s design')],
            'form.settings_changed' => ['data', __('Changed a form\'s settings')],
            'form.shared' => ['data', __('Changed who a form is shared with')],
            'form.archived' => ['data', __('Archived a form')],
            'form.restored' => ['data', __('Restored a form')],
            'form.deleted' => ['data', __('Deleted a form')],
            'form.webhook_secret_reset' => ['data', __('Made a new webhook secret')],
            'responses.archived' => ['data', __('Archived responses')],
            'responses.restored' => ['data', __('Restored responses')],
            'responses.flagged' => ['data', __('Flagged responses')],
            'responses.purged' => ['data', __('Deleted all responses')],
            'zone.created' => ['data', __('Made a zone')],
            'zone.updated' => ['data', __('Changed a zone\'s details')],
            'zone.changed' => ['data', __('Changed a zone\'s data')],
            'zone.deleted' => ['data', __('Deleted a zone')],
        ];
    }

    /** An event's kind. */
    public static function category(string $event): string
    {
        return self::all()[$event][0] ?? 'data';
    }

    /** How an event reads. */
    public static function label(string $event): string
    {
        return self::all()[$event][1] ?? $event;
    }

    /**
     * The events of one kind.
     *
     * @return list<string>
     */
    public static function of(string $category): array
    {
        return array_keys(array_filter(self::all(), fn (array $event) => $event[0] === $category));
    }
}
