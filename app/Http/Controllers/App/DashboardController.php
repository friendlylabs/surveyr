<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Report;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use App\Models\Zone;
use App\Policies\Concerns\ChecksWorkspaceRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * DashboardController
 *
 * The first page after sign-in: counts, responses over time and the most active forms, over what the user can see.
 */
class DashboardController extends Controller
{
    use ChecksWorkspaceRole;

    /** Days of daily counts the chart gets (its range switch picks from them). */
    const SERIES_DAYS = 365;

    /** Forms in the most active list. */
    const ACTIVE_FORMS = 6;

    /** The dashboard. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $forms = $this->visibleForms($user);

        $this->hasForms = (clone $forms)->exists();
        if ($this->hasForms) {
            $responses = fn (): Builder => Submission::query()->active()->whereIn('form_id', (clone $forms)->select('forms.id'));

            $this->counts = $this->counts($user, $forms);
            $this->summary = $this->summary($responses);
            $this->series = $this->series($responses);
            $this->activeForms = $this->activeForms($responses);
        }

        return view('app.dashboard.index', $this->data);
    }

    /** Forms the user can see, archived ones too; the workspace's managers see all. */
    private function visibleForms(User $user): Builder
    {
        return Form::query()->unless($this->managesWorkspace($user), fn (Builder $query) => $query->visibleTo($user));
    }

    /** Spaces the user is in; the workspace's managers see all. */
    private function visibleSpaces(User $user): Builder
    {
        return Space::query()->unless($this->managesWorkspace($user), fn (Builder $query) => $query->whereHas('members', fn (Builder $query) => $query->whereKey($user->id)));
    }

    /**
     * Forms in use, and the spaces, reports and zones the user can see.
     *
     * @return array{forms: int, spaces: int, reports: int, zones: int}
     */
    private function counts(User $user, Builder $forms): array
    {
        return [
            'forms' => (clone $forms)->archived(false)->count(),
            'spaces' => $this->visibleSpaces($user)->count(),
            'reports' => Report::query()->unless($this->managesWorkspace($user), fn (Builder $query) => $query->readableBy($user))->count(),
            'zones' => Zone::query()->count(),
        ];
    }

    /**
     * Responses in all, in the last 30 days (today included, as the chart counts them) and in the 30 before.
     *
     * @param  callable(): Builder  $responses
     * @return array{total: int, recent: int, previous: int}
     */
    private function summary(callable $responses): array
    {
        $recentStart = CarbonImmutable::today()->subDays(29);

        return [
            'total' => $responses()->count(),
            'recent' => $responses()->where('created_at', '>=', $recentStart)->count(),
            'previous' => $responses()->where('created_at', '>=', $recentStart->subDays(30))->where('created_at', '<', $recentStart)->count(),
        ];
    }

    /**
     * Responses per day for the last SERIES_DAYS days, oldest first.
     *
     * @param  callable(): Builder  $responses
     * @return list<array{date: string, count: int}>
     */
    private function series(callable $responses): array
    {
        $start = CarbonImmutable::today()->subDays(self::SERIES_DAYS - 1);
        $counts = $responses()
            ->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $days = [];
        for ($i = 0; $i < self::SERIES_DAYS; $i++) {
            $date = $start->addDays($i)->toDateString();
            $days[] = ['date' => $date, 'count' => (int) ($counts[$date] ?? 0)];
        }

        return $days;
    }

    /**
     * The forms with the most responses: each with its total, last 30 days' count and latest response.
     *
     * @param  callable(): Builder  $responses
     * @return Collection<int, array{form: Form, total: int, recent: int, latest: CarbonImmutable}>
     */
    private function activeForms(callable $responses): Collection
    {
        $rows = $responses()
            ->selectRaw('form_id, COUNT(*) as total, SUM(created_at >= ?) as recent, MAX(created_at) as latest', [CarbonImmutable::today()->subDays(29)])
            ->groupBy('form_id')
            ->orderByDesc('total')
            ->limit(self::ACTIVE_FORMS)
            ->toBase()
            ->get();
        $forms = Form::query()->whereIn('id', $rows->pluck('form_id'))->get()->keyBy('id');

        return $rows->filter(fn (object $row) => $forms->has($row->form_id))->map(fn (object $row) => [
            'form' => $forms[$row->form_id],
            'total' => (int) $row->total,
            'recent' => (int) $row->recent,
            'latest' => CarbonImmutable::parse($row->latest),
        ])->values();
    }

    /** Registers the dashboard route. */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('dashboard');
    }
}
