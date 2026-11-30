<?php

namespace App\Support\Connectors;

use App\Models\Connector;
use App\Models\Form;
use App\Models\User;
use App\Notifications\ResponsesDigest;
use App\Support\CurrentWorkspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Digests
 *
 * Email digests (Connector::DIGEST): each day, or once a week, at its hour (the install's time zone), every recipient
 * gets the new responses to the followed forms they may see, a line per form with a link to it. Nothing is sent to
 * someone with nothing new, or who has left the workspace. Run hourly (routes/console.php).
 *   Digests::sendDue()           sends the digests whose time has come
 *   Digests::send($connector)    sends one now, covering what came in since it last ran
 */
class Digests
{
    /** How often a digest goes out. */
    const FREQUENCIES = ['daily', 'weekly'];

    /** Most forms listed in one email; the rest are counted. */
    const MAX_FORMS = 20;

    /** Sends every digest whose time has come; one that fails notes why and the rest carry on. */
    public static function sendDue(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $sent = 0;
        Connector::withoutGlobalScopes()->ofType(Connector::DIGEST)->with('workspace')->each(function (Connector $connector) use ($now, &$sent) {
            if (! self::isDue($connector, $now)) {
                return;
            }
            try {
                self::send($connector, $now);
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
                $connector->ran($exception->getMessage());
            }
        });

        return $sent;
    }

    /** Whether the digest goes out at this hour: its hour (and weekday) now, and not already sent this hour. */
    public static function isDue(Connector $connector, CarbonInterface $now): bool
    {
        $local = $now->copy()->setTimezone(config('app.timezone'));
        if ($local->hour !== (int) $connector->setting('hour', 8)) {
            return false;
        }
        if ($connector->setting('frequency') === 'weekly' && $local->dayOfWeekIso !== (int) $connector->setting('weekday', 1)) {
            return false;
        }

        return ! $connector->last_run_at || $connector->last_run_at->lt($now->copy()->subMinutes(50));
    }

    /** Sends the digest: each recipient the forms with something new since it last ran (a day or a week back at first). */
    public static function send(Connector $connector, ?CarbonInterface $now = null): void
    {
        $now ??= now();
        $since = $connector->last_run_at ?? ($connector->setting('frequency') === 'weekly' ? $now->copy()->subWeek() : $now->copy()->subDay());

        app(CurrentWorkspace::class)->run($connector->workspace, function () use ($connector, $since, $now) {
            // each followed form's new responses, counted once for every recipient
            $counts = $connector->followedForms()->whereNull('forms.archived_at')
                ->withCount(['submissions as new_count' => fn (Builder $query) => $query->active()->where('created_at', '>=', $since)->where('created_at', '<', $now)])
                ->get()->filter(fn (Form $form) => $form->new_count > 0)->sortByDesc('new_count');

            foreach (self::recipients($connector) as $user) {
                $forms = $counts->filter(fn (Form $form) => Gate::forUser($user)->allows('view', $form))->values();
                if ($forms->isEmpty()) {
                    continue;
                }
                $user->notify(new ResponsesDigest(
                    $connector->name,
                    $since,
                    $forms->take(self::MAX_FORMS)->map(fn (Form $form) => ['title' => $form->title, 'count' => $form->new_count, 'url' => route('forms.show', $form)])->all(),
                    $forms->sum('new_count'),
                    max(0, $forms->count() - self::MAX_FORMS),
                ));
            }
        });

        $connector->ran();
    }

    /**
     * The people it goes to who are still in the workspace and not disabled.
     *
     * @return iterable<User>
     */
    private static function recipients(Connector $connector): iterable
    {
        return $connector->workspace->members()->whereIn('users.id', (array) $connector->setting('recipients', []))
            ->whereNull('users.disabled_at')->get();
    }
}
