<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\Integration;
use App\Support\Api\Abilities;
use App\Support\Api\Lifetimes;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * IntegrationsController
 *
 * Integrations › API keys, for the workspace's Owner and Admins (IntegrationPolicy): integration keys made for a system
 * rather than a person, each with abilities and every form or chosen ones. Making or rotating a key answers with it,
 * the only time it's shown (pages/integrations.js); editing changes what the key may do at once; revoking ends it.
 */
class IntegrationsController extends Controller
{
    /** Rows per page on the keys list. */
    const PER_PAGE = 20;

    /** The keys, newest first. */
    public function index(): View
    {
        Gate::authorize('viewAny', Integration::class);

        $this->integrations = Integration::query()->with(['user', 'forms:id,hash,title', 'tokens'])
            ->latest()
            ->paginate(self::PER_PAGE);
        $this->formOptions = Form::query()->archived(false)->orderBy('title')->pluck('title', 'hash')->all();
        $this->abilities = Abilities::all();
        $this->lifetimes = Lifetimes::options();

        return view('app.integrations.index', $this->data);
    }

    /** Makes a key; the reply carries it. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Integration::class);
        $data = $this->validated($request, withLifetime: true);

        $key = DB::transaction(function () use ($request, $data) {
            $integration = new Integration($this->attributes($data));
            $integration->user()->associate($request->user());
            $integration->save();
            $this->syncForms($integration, $data);

            return $integration->issueToken(Lifetimes::expiresAt($data['expires']));
        });
        $this->key = $key->plainTextToken;
        Audit::record('key.created', $key->accessToken->tokenable, ['abilities' => $key->accessToken->abilities, 'expires_at' => $key->accessToken->expires_at]);

        return $this->jsonSuccess(__('Key made. Copy it now: it won\'t be shown again.'));
    }

    /** Changes the key's name, abilities and forms; the key itself stays the same. */
    public function update(Request $request, Integration $integration): JsonResponse
    {
        Gate::authorize('update', $integration);
        $data = $this->validated($request, withLifetime: false);

        DB::transaction(function () use ($integration, $data) {
            $integration->update($this->attributes($data));
            $this->syncForms($integration, $data);
            $integration->tokens()->update(['abilities' => json_encode(Abilities::clean($data['abilities']))]);
        });
        $this->redirect = url()->previous();

        Audit::record('key.updated', $integration, ['abilities' => $integration->abilities, 'forms' => $integration->all_forms ? 'all' : $integration->forms()->count()]);

        return $this->jsonSuccess(__('Key updated'));
    }

    /** Gives the key a new secret (Integration::rotateToken); the old one stops at once. */
    public function rotate(Integration $integration): JsonResponse
    {
        Gate::authorize('update', $integration);

        $this->key = $integration->rotateToken();

        Audit::record('key.rotated', $integration);

        return $this->jsonSuccess(__('Key replaced. Copy the new one now; the old one no longer works.'));
    }

    /** Revokes the key: anything using it stops working at once. */
    public function destroy(Integration $integration): JsonResponse
    {
        Gate::authorize('delete', $integration);

        DB::transaction(function () use ($integration) {
            $integration->tokens()->delete();
            $integration->delete();
        });
        $this->redirect = url()->previous();

        Audit::record('key.revoked', $integration);

        return $this->jsonSuccess(__('Key revoked'));
    }

    /**
     * The posted key, checked.
     *
     * @return array{name: string, description: ?string, abilities: list<string>, scope: string, forms?: list<string>, expires?: string}
     */
    private function validated(Request $request, bool $withLifetime): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:'.Integration::NAME_MAX],
            'description' => ['nullable', 'string', 'max:300'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['string', Rule::in(array_keys(Abilities::all()))],
            'scope' => ['required', Rule::in(['all', 'chosen'])],
            'forms' => ['required_if:scope,chosen', 'array'],
            'forms.*' => ['string'],
            ...($withLifetime ? ['expires' => ['required', Rule::in(array_keys(Lifetimes::options()))]] : []),
        ], ['forms.required_if' => __('Choose at least one form, or let the key reach every form.')]);
    }

    /**
     * The key's own columns from the posted data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'abilities' => Abilities::clean($data['abilities']),
            'all_forms' => $data['scope'] === 'all',
        ];
    }

    /**
     * The chosen forms (this workspace's only); none when the key reaches every form.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncForms(Integration $integration, array $data): void
    {
        $chosen = $data['scope'] === 'chosen' ? Form::query()->whereIn('hash', $data['forms'] ?? [])->pluck('id') : collect();
        $integration->forms()->sync($chosen);
    }

    /** Registers the routes. */
    public static function routes(): void
    {
        Route::get('/', [self::class, 'index'])->name('integrations');
        Route::post('/keys', [self::class, 'store'])->name('integrations.store');
        Route::post('/keys/{integration}', [self::class, 'update'])->name('integrations.update');
        Route::post('/keys/{integration}/rotate', [self::class, 'rotate'])->name('integrations.rotate');
        Route::post('/keys/{integration}/delete', [self::class, 'destroy'])->name('integrations.destroy');

        ConnectorsController::routes();
    }
}
