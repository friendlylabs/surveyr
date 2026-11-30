<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Connector;
use App\Models\Form;
use App\Support\Audit;
use App\Support\Connectors\Connectors;
use App\Support\Connectors\Digests;
use App\Support\Connectors\GoogleSheets;
use App\Support\CurrentWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * ConnectorsController
 *
 * Integrations › Connectors, for the workspace's Owner and Admins: email digests (Digests) and Google Sheets copies
 * (GoogleSheets), each following every form or chosen ones. A Google Sheets connector is made, then its Google account
 * connected: the admin goes to Google and back (google, googleCallback), a spreadsheet is made, and the responses
 * already in are copied over.
 */
class ConnectorsController extends Controller
{
    /** Rows per page. */
    const PER_PAGE = 20;

    /** Where a Google connection in progress remembers its connector, by state. */
    const STATE_SESSION = 'connectors.google_state';

    /** The connectors, newest first. */
    public function index(): View
    {
        Gate::authorize('viewAny', Connector::class);

        $this->connectors = Connector::query()->with(['forms:id,hash,title'])->latest()->paginate(self::PER_PAGE);
        $this->formOptions = Form::query()->archived(false)->orderBy('title')->pluck('title', 'hash')->all();
        $this->memberOptions = app(CurrentWorkspace::class)->get()->members()->whereNull('users.disabled_at')->orderBy('name')->pluck('name', 'hash')->all();
        $members = app(CurrentWorkspace::class)->get()->members()->get(['users.id', 'users.hash', 'users.name']);
        $this->memberNames = $members->pluck('name', 'id')->all();
        $this->memberHashes = $members->pluck('hash', 'id')->all();
        $this->googleReady = GoogleSheets::configured();
        $this->weekdays = collect(range(1, 7))->mapWithKeys(fn (int $day) => [$day => now()->startOfWeek()->addDays($day - 1)->translatedFormat('l')])->all();
        $this->hours = collect(range(0, 23))->mapWithKeys(fn (int $hour) => [$hour => sprintf('%02d:00', $hour)])->all();

        return view('app.integrations.connectors', $this->data);
    }

    /** Sets one up. A Google Sheets connector goes on to Google to connect its account. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Connector::class);
        $type = $request->validate(['type' => ['required', Rule::in([Connector::DIGEST, Connector::SHEETS])]])['type'];
        if ($type === Connector::SHEETS && ! GoogleSheets::configured()) {
            return $this->jsonError(__('Google isn\'t set up yet. An install admin adds it under Admin › Settings › Connectors.'), 422);
        }
        $data = $this->validated($request, $type);

        $connector = DB::transaction(function () use ($request, $type, $data) {
            $connector = new Connector(['type' => $type, 'name' => $data['name'], 'all_forms' => $data['scope'] === 'all', 'settings' => $this->settings($type, $data)]);
            $connector->user()->associate($request->user());
            $connector->save();
            $this->syncForms($connector, $data);

            return $connector;
        });

        Audit::record('connector.created', $connector, ['type' => $type]);
        if ($type === Connector::SHEETS) {
            $this->redirect = route('connectors.google', $connector);

            return $this->jsonSuccess(__('Connector made. Connect a Google account next.'));
        }
        $this->redirect = route('connectors');

        return $this->jsonSuccess(__('Digest set up'));
    }

    /** Changes its name, forms and (a digest's) schedule and recipients. */
    public function update(Request $request, Connector $connector): JsonResponse
    {
        Gate::authorize('update', $connector);
        $data = $this->validated($request, $connector->type);

        DB::transaction(function () use ($connector, $data) {
            $connector->fill(['name' => $data['name'], 'all_forms' => $data['scope'] === 'all']);
            $connector->settings = [...($connector->settings ?? []), ...$this->settings($connector->type, $data)];
            $connector->save();
            $this->syncForms($connector, $data);
        });
        $this->redirect = route('connectors');

        Audit::record('connector.updated', $connector);

        return $this->jsonSuccess(__('Connector saved'));
    }

    /** Sends a digest now, covering what came in since it last went out. */
    public function send(Connector $connector): JsonResponse
    {
        Gate::authorize('update', $connector);
        abort_unless($connector->type === Connector::DIGEST, 404);

        Digests::send($connector);
        $this->redirect = route('connectors');

        return $this->jsonSuccess(__('Digest sent to those with something new'));
    }

    /** Removes it. A spreadsheet stays in its Google account. */
    public function destroy(Connector $connector): JsonResponse
    {
        Gate::authorize('delete', $connector);
        $connector->delete();
        $this->redirect = route('connectors');

        Audit::record('connector.deleted', $connector);

        return $this->jsonSuccess(__(':name removed', ['name' => $connector->name]));
    }

    /** Sends the admin to Google to connect (or reconnect) the connector's account. */
    public function google(Request $request, Connector $connector): RedirectResponse
    {
        Gate::authorize('update', $connector);
        abort_unless($connector->type === Connector::SHEETS && GoogleSheets::configured(), 404);

        $state = Str::random(40);
        $request->session()->put(self::STATE_SESSION, ['state' => $state, 'connector' => $connector->hash]);

        return redirect()->away(GoogleSheets::authUrl($state));
    }

    /** Back from Google: connects the account, makes the spreadsheet and copies the responses already in. */
    public function googleCallback(Request $request): RedirectResponse
    {
        $pending = $request->session()->pull(self::STATE_SESSION);
        if (! $pending || ! hash_equals($pending['state'], (string) $request->query('state'))) {
            return redirect()->route('connectors')->with('toast', __('That Google sign-in had expired. Try connecting again.'));
        }
        $connector = Connector::query()->where('hash', $pending['connector'])->firstOrFail();
        Gate::authorize('update', $connector);

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('connectors')->with('toast', __('Google wasn\'t connected.'));
        }

        try {
            $first = ! $connector->setting('spreadsheet_id');
            GoogleSheets::connect($connector, (string) $request->query('code'));
        } catch (RuntimeException $exception) {
            $connector->ran($exception->getMessage());

            return redirect()->route('connectors')->with('toast', $exception->getMessage());
        }
        if ($first) {
            Connectors::backfill($connector);
        }
        Audit::record('connector.connected', $connector, ['account' => $connector->setting('account')]);

        return redirect()->route('connectors')->with('toast', $first
            ? __('Connected. The spreadsheet fills with the responses already in, then each new one.')
            : __('Google connected again.'));
    }

    /**
     * The fields, for the connector's type.
     *
     * @return array<string, mixed>
     */
    private function validated(Request $request, string $type): array
    {
        $digest = $type === Connector::DIGEST;

        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'scope' => ['required', Rule::in(['all', 'chosen'])],
            'forms' => ['array', 'required_if:scope,chosen'],
            'forms.*' => ['string'],
            'frequency' => [Rule::requiredIf($digest), Rule::in(Digests::FREQUENCIES)],
            'weekday' => ['nullable', 'integer', 'between:1,7'],
            'hour' => [Rule::requiredIf($digest), 'integer', 'between:0,23'],
            'recipients' => [Rule::requiredIf($digest), 'array', $digest ? 'min:1' : 'nullable'],
            'recipients.*' => ['string'],
        ], ['recipients.required' => __('Pick who gets it.'), 'recipients.min' => __('Pick who gets it.'), 'forms.required_if' => __('Pick the forms, or follow every form.')]);
    }

    /**
     * A digest's schedule and recipients (only workspace members); a spreadsheet has none to change here.
     *
     * @return array<string, mixed>
     */
    private function settings(string $type, array $data): array
    {
        if ($type !== Connector::DIGEST) {
            return [];
        }
        $members = app(CurrentWorkspace::class)->get()->members()->whereIn('users.hash', $data['recipients'] ?? [])->pluck('users.id')->all();

        return [
            'frequency' => $data['frequency'],
            'weekday' => (int) ($data['weekday'] ?? 1),
            'hour' => (int) $data['hour'],
            'recipients' => array_values(array_map('intval', $members)),
        ];
    }

    /** Keeps the chosen forms (rows already there keep their spreadsheet tab); following every form keeps them as they are. */
    private function syncForms(Connector $connector, array $data): void
    {
        if ($data['scope'] === 'chosen') {
            $connector->forms()->sync(Form::query()->whereIn('hash', $data['forms'] ?? [])->pluck('id')->all());
        }
    }

    /** Registers the routes (inside the integrations prefix). */
    public static function routes(): void
    {
        Route::get('/connectors', [self::class, 'index'])->name('connectors');
        Route::post('/connectors', [self::class, 'store'])->name('connectors.store');
        Route::get('/connectors/google/callback', [self::class, 'googleCallback'])->name('connectors.google.callback');
        Route::post('/connectors/{connector}', [self::class, 'update'])->name('connectors.update');
        Route::post('/connectors/{connector}/send', [self::class, 'send'])->middleware('throttle:6,1')->name('connectors.send');
        Route::post('/connectors/{connector}/delete', [self::class, 'destroy'])->name('connectors.destroy');
        Route::get('/connectors/{connector}/google', [self::class, 'google'])->name('connectors.google');
    }
}
