<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V2\FormResource;
use App\Models\Form;
use App\Models\Integration;
use App\Support\Api\Abilities;
use App\Support\Api\TokenAccess;
use App\Support\Audit;
use App\Support\FormContent;
use App\Support\FormSchema;
use App\Support\Webhooks;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * FormsController
 *
 * Forms on the API, the ones the token's owner may reach (TokenAccess). Reading (forms:read): newest change first, and
 * one form with its definition. Changing (forms:write): making a form, its settings (title, description, schedule,
 * access code, where respondents go after, webhook), its definition against the revision it was read at (409 when
 * someone saved since, FormContent), archiving and restoring it. Sharing and spaces stay in the app.
 */
#[Group('Forms', 'Reading forms, making them, and changing their settings and design.', weight: 2)]
class FormsController extends Controller
{
    /** Most forms on a page. */
    const MAX_PER_PAGE = 100;

    /** Takes what the token may reach. */
    public function __construct(private TokenAccess $access) {}

    /**
     * List forms.
     *
     * The forms the token reaches, the most recently changed first.
     *
     * @queryParam archived boolean Archived forms instead of those in use. Example: false
     * @queryParam per_page integer Forms on a page, 1 to 100. Example: 25
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'archived' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'between:1,'.self::MAX_PER_PAGE],
        ]);

        $forms = $this->access->forms($request->user())
            ->archived($request->boolean('archived'))
            ->withCount(['submissions' => fn (Builder $query) => $query->active()])
            ->latest('updated_at')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return FormResource::collection($forms);
    }

    /**
     * Get a form.
     *
     * One form, with its definition (the SurveyJS JSON) and its revision.
     */
    public function show(Request $request, Form $form): FormResource
    {
        abort_unless($this->access->canRead($request->user(), $form), 404, __('The requested record was not found'));

        return (new FormResource($form->loadCount(['submissions' => fn (Builder $query) => $query->active()])))->withContent();
    }

    /**
     * Create a form.
     *
     * Owned by the token's person, or by whoever made the integration key. It starts empty unless `content` comes with
     * it. A key limited to chosen forms reaches the forms it makes.
     */
    public function store(Request $request): JsonResponse
    {
        $owner = $request->user();
        abort_unless($this->access->can($owner, 'create', Form::class), 403, __('This key can\'t make forms.'));
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'content' => ['sometimes', 'array'],
        ]);
        if (isset($data['content']) && ($problem = FormContent::problem($data['content']))) {
            return $this->jsonError($problem, 422);
        }

        $form = DB::transaction(function () use ($data, $owner) {
            $content = FormSchema::clean($data['content'] ?? ['pages' => [['name' => 'page1', 'elements' => []]]]);
            $form = new Form([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'content' => FormContent::withTitle($content, $data['title']),
            ]);
            $form->user_id = $owner instanceof Integration ? $owner->user_id : $owner->id;
            $form->save();
            if ($owner instanceof Integration && ! $owner->all_forms) {
                $owner->forms()->attach($form);
            }

            return $form;
        });

        Audit::record('form.created', $form);

        return (new FormResource($form->fresh()->loadCount('submissions')))->withContent()->response()->setStatusCode(201);
    }

    /**
     * Change a form's settings.
     *
     * Fields left out stay as they are. Dates are ISO 8601, `null` for no limit; an empty access code or address takes
     * it off.
     */
    public function update(Request $request, Form $form): FormResource
    {
        $this->authorizeChange($request, $form, 'update');
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'opens_at' => ['sometimes', 'nullable', 'date'],
            'closes_at' => ['sometimes', 'nullable', 'date'],
            'access_code' => ['sometimes', 'nullable', 'string', 'min:4', 'max:64'],
            'redirect_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
            'webhook_url' => ['sometimes', 'nullable', 'url:http,https', 'max:2048'],
        ]);

        $opensAt = array_key_exists('opens_at', $data) ? ($data['opens_at'] ? Carbon::parse($data['opens_at']) : null) : $form->opens_at;
        $closesAt = array_key_exists('closes_at', $data) ? ($data['closes_at'] ? Carbon::parse($data['closes_at']) : null) : $form->closes_at;
        if ($opensAt && $closesAt && $closesAt->lte($opensAt)) {
            throw ValidationException::withMessages(['closes_at' => __('Close it after it opens.')]);
        }

        DB::transaction(function () use ($form, $data, $opensAt, $closesAt) {
            if (array_key_exists('title', $data)) {
                $form->title = $data['title'];
                FormContent::change($form, fn (array $content) => FormContent::withTitle($content, $data['title']));
            }
            if (array_key_exists('description', $data)) {
                $form->description = $data['description'];
            }
            if (array_key_exists('redirect_url', $data)) {
                FormContent::change($form, fn (array $content) => FormContent::withRedirect($content, $data['redirect_url']));
            }
            if (array_key_exists('access_code', $data)) {
                $form->access_code = filled($data['access_code']) ? $data['access_code'] : null;
            }
            if (array_key_exists('webhook_url', $data)) {
                $form->webhook_url = $data['webhook_url'];
                // a webhook signs its requests; it gets its secret when it's first set and keeps it
                if ($form->webhook_url && ! $form->webhook_secret) {
                    $form->webhook_secret = Webhooks::secret();
                }
            }
            $form->opens_at = $opensAt;
            $form->closes_at = $closesAt;
            $form->save();
        });
        Audit::record('form.settings_changed', $form, ['fields' => array_keys($data)]);

        return (new FormResource($form->fresh()->loadCount(['submissions' => fn (Builder $query) => $query->active()])))->withContent();
    }

    /**
     * Save a form's design.
     *
     * Saves the definition (the SurveyJS JSON) when `revision` is still the latest. When someone has saved since, it
     * answers 409 with the latest `revision`: read the form again before saving.
     */
    public function updateContent(Request $request, Form $form): JsonResponse|FormResource
    {
        $this->authorizeChange($request, $form, 'update');
        $data = $request->validate([
            'content' => ['required', 'array'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);
        if ($problem = FormContent::problem($data['content'])) {
            return $this->jsonError($problem, 422);
        }

        $saved = FormContent::save($form, $data['content'], $data['revision']);
        if (! $saved) {
            $this->revision = $form->fresh()->revision;

            return $this->jsonError(__('Someone saved changes to this form since that revision. Read it again before saving.'), 409);
        }

        Audit::recordOnce('form.design_changed', $saved);

        return (new FormResource($saved->loadCount(['submissions' => fn (Builder $query) => $query->active()])))->withContent();
    }

    /**
     * Archive a form.
     *
     * It stops taking responses and leaves the list; its responses stay.
     */
    public function archive(Request $request, Form $form): FormResource
    {
        return $this->setArchived($request, $form, true);
    }

    /**
     * Restore a form.
     *
     * Brings an archived form back.
     */
    public function restore(Request $request, Form $form): FormResource
    {
        return $this->setArchived($request, $form, false);
    }

    /** Archives or restores the form. */
    private function setArchived(Request $request, Form $form, bool $archived): FormResource
    {
        $this->authorizeChange($request, $form, 'archive');
        $form->forceFill(['archived_at' => $archived ? ($form->archived_at ?? now()) : null])->save();
        Audit::record($archived ? 'form.archived' : 'form.restored', $form);

        return new FormResource($form->loadCount(['submissions' => fn (Builder $query) => $query->active()]));
    }

    /** A form the token can't reach is not found; one it reaches but may not change is forbidden. */
    private function authorizeChange(Request $request, Form $form, string $ability): void
    {
        $owner = $request->user();
        abort_unless($this->access->canRead($owner, $form), 404, __('The requested record was not found'));
        abort_unless($this->access->can($owner, $ability, $form), 403, __('You can\'t change this form.'));
    }

    /** Registers the routes. */
    public static function routes(): void
    {
        Route::middleware('abilities:'.Abilities::FORMS_READ)->group(function () {
            Route::get('/forms', [self::class, 'index'])->name('forms.index');
            Route::get('/forms/{form}', [self::class, 'show'])->name('forms.show');
        });
        Route::middleware('abilities:'.Abilities::FORMS_WRITE)->group(function () {
            Route::post('/forms', [self::class, 'store'])->name('forms.store');
            Route::patch('/forms/{form}', [self::class, 'update'])->name('forms.update');
            Route::put('/forms/{form}/content', [self::class, 'updateContent'])->name('forms.content.update');
            Route::post('/forms/{form}/archive', [self::class, 'archive'])->name('forms.archive');
            Route::post('/forms/{form}/restore', [self::class, 'restore'])->name('forms.restore');
        });
    }
}
