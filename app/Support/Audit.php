<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Integration;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Audit
 *
 * Writes the audit trail (AuditLog): the event (AuditEvents), who did it (the signed-in person or the API token's
 * owner, unless given), what it was done to (its name kept as it was), what changed, and from where. The workspace is
 * the subject's, else the current one; `false` files it under the install (sign-ins, users, settings). Never fails
 * the action it records: a write that fails is reported and skipped.
 *   Audit::record('form.archived', $form)
 *   Audit::record('settings.updated', properties: ['group' => 'notifications'], workspace: false)
 *   Audit::recordOnce('form.design_changed', $form)     at most once per person and subject every COALESCE_MINUTES
 */
class Audit
{
    /** Minutes a recordOnce event stays quiet after it's written (autosaves and live editing would flood the trail). */
    const COALESCE_MINUTES = 15;

    /** Property names whose values are never kept. */
    const SECRET_KEYS = ['password', 'secret', 'token', 'key', 'access_code', 'client_secret', 'refresh_token'];

    /**
     * Records an event.
     *
     * @param  array<string, mixed>  $properties
     * @param  Workspace|false|null  $workspace  the workspace it's filed under; null for the subject's or the current one, false for none
     */
    public static function record(
        string $event,
        ?Model $subject = null,
        array $properties = [],
        Workspace|false|null $workspace = null,
        ?Authenticatable $actor = null,
    ): ?AuditLog {
        try {
            $actor ??= auth()->user();
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

            return AuditLog::create([
                'workspace_id' => $workspace === false ? null : ($workspace?->id ?? $subject?->getAttribute('workspace_id') ?? app(CurrentWorkspace::class)->id()),
                'event' => $event,
                'actor_type' => match (true) {
                    $actor instanceof Integration => 'integration',
                    $actor instanceof User => 'user',
                    default => 'system',
                },
                'actor_id' => $actor?->getAuthIdentifier(),
                'actor_name' => $actor ? Str::limit((string) ($actor->name ?? ''), 250, '') : null,
                'subject_type' => $subject ? Str::snake(class_basename($subject)) : null,
                'subject_id' => $subject?->getKey(),
                'subject_label' => $subject ? Str::limit((string) ($subject->getAttribute('title') ?? $subject->getAttribute('name') ?? $subject->getAttribute('email') ?? ''), 250, '') ?: null : null,
                'properties' => self::clean($properties) ?: null,
                'via' => match (true) {
                    $request === null => 'console',
                    $request->is('api/*') => 'api',
                    default => 'web',
                },
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') ?: null : null,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Records an event unless the same person recorded it for the same subject in the last COALESCE_MINUTES.
     *
     * @param  array<string, mixed>  $properties
     */
    public static function recordOnce(string $event, Model $subject, array $properties = []): ?AuditLog
    {
        $actor = auth()->user();
        $key = 'audit:'.$event.':'.class_basename($subject).':'.$subject->getKey().':'.class_basename((string) ($actor ? $actor::class : 'system')).':'.($actor?->getAuthIdentifier() ?? 0);

        return Cache::add($key, true, now()->addMinutes(self::COALESCE_MINUTES)) ? self::record($event, $subject, $properties) : null;
    }

    /**
     * Before and after of the fields that changed on a model just saved (secrets left out).
     *
     * @param  list<string>  $fields
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public static function changes(Model $model, array $fields): array
    {
        $changes = [];
        foreach ($fields as $field) {
            if ($model->wasChanged($field)) {
                $changes[$field] = ['from' => $model->getPrevious()[$field] ?? null, 'to' => $model->getAttribute($field)];
            }
        }

        return $changes;
    }

    /**
     * The properties with secret values taken out (only whether one was set is kept).
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function clean(array $properties): array
    {
        foreach ($properties as $key => $value) {
            if (is_string($key) && Str::contains(Str::lower($key), self::SECRET_KEYS)) {
                $properties[$key] = filled($value) ? '••••' : null;
            } elseif (is_array($value)) {
                $properties[$key] = self::clean($value);
            } elseif ($value instanceof \DateTimeInterface) {
                $properties[$key] = $value->format(DATE_ATOM);
            }
        }

        return $properties;
    }
}
