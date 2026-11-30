<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V2\ResponseResource;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Support\Api\Abilities;
use App\Support\Api\TokenAccess;
use App\Support\ResponseIntake;
use App\Support\ResponsesQuery;
use App\Support\UploadLimits;
use Carbon\CarbonInterface;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * ResponsesController
 *
 * A form's responses on the API, for forms the token's owner may reach. Reading (responses:read): oldest first, so a
 * sync can page forward and come back with `since`, narrowed the same way as the responses table (ResponsesQuery: a
 * saved view, filters, a search, archived ones); and one response. Sending (responses:write): files first, each
 * uploaded on its own and referred to in the answers as "upload:{id}", then the response (ResponseIntake). A client id
 * makes sending safe to repeat: the form's response with that id comes back instead of a second one.
 */
#[Group('Responses', 'Reading a form\'s responses, and sending new ones with their files.', weight: 3)]
class ResponsesController extends Controller
{
    /** Most responses on a page. */
    const MAX_PER_PAGE = 200;

    /** How long a file uploaded by a token waits for its response, in hours (as Upload::ORPHAN_HOURS). */
    const UPLOAD_HOURS = 24;

    /** How far ahead of the server's clock submitted_at may be, in minutes. */
    const CLOCK_SKEW_MINUTES = 5;

    /** Takes what the token may reach. */
    public function __construct(private TokenAccess $access) {}

    /**
     * List a form's responses.
     *
     * Oldest first, so a sync can page forward and come back later with `since`. Narrowed like the responses table: a
     * saved view, filters, a search, or archived responses.
     *
     * @queryParam since string Only responses submitted at or after this time (ISO 8601). Example: 2026-11-01T00:00:00Z
     * @queryParam view string A saved view's id: its filters apply.
     * @queryParam filters string Filters as the responses table sends them: base64url-encoded JSON {from, to, rules}.
     * @queryParam q string Only responses whose answers contain this text.
     * @queryParam archived boolean Archived responses instead of those in use. Example: false
     * @queryParam per_page integer Responses on a page, 1 to 200. Example: 50
     */
    public function index(Request $request, Form $form): AnonymousResourceCollection
    {
        $this->authorizeForm($request, $form);
        $request->validate([
            'since' => ['sometimes', 'date'],
            'view' => ['sometimes', 'string'],
            'filters' => ['sometimes', 'string'],
            'q' => ['sometimes', 'string', 'max:200'],
            'archived' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'between:1,'.self::MAX_PER_PAGE],
        ]);

        $responses = ResponsesQuery::from($request, $form)->query()
            ->when($request->date('since'), fn ($query, $since) => $query->where('created_at', '>=', $since))
            ->with(['collector', 'uploads', 'form.flagGroup'])
            ->oldest()->oldest('id')
            ->paginate($request->integer('per_page', 50))
            ->withQueryString();

        return ResponseResource::collection($responses);
    }

    /**
     * Get a response.
     *
     * One response, archived or not, with its files as links that work for an hour.
     */
    public function show(Request $request, Form $form, Submission $response): ResponseResource
    {
        $this->authorizeForm($request, $form);
        abort_unless($response->form_id === $form->id, 404, __('The requested record was not found'));

        return new ResponseResource($response->load(['collector', 'uploads', 'form.flagGroup']));
    }

    /**
     * Send a response.
     *
     * Upload its files first and put each `reference` in the answers. A response collected offline carries
     * `submitted_at` and is taken if the form was open then; otherwise the form must be open now. With a `client_id`,
     * sending it again returns the response already stored (200) instead of a second one (201). The access code doesn't
     * apply to tokens.
     */
    public function store(Request $request, Form $form): JsonResponse
    {
        $this->authorizeForm($request, $form);
        $data = $request->validate([
            'answers' => ['present', 'array'],
            'client_id' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'submitted_at' => ['sometimes', 'nullable', 'date', 'before:'.now()->addMinutes(self::CLOCK_SKEW_MINUTES)->toIso8601String()],
            'meta' => ['sometimes', 'nullable', 'array'],
            'meta.locale' => ['nullable', 'string', 'max:10'],
            'meta.seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        $submittedAt = isset($data['submitted_at']) ? Carbon::parse($data['submitted_at']) : null;
        if (! $this->wasOpen($form, $submittedAt ?? now())) {
            return $this->jsonError(__('This form wasn\'t taking responses then.'), 409);
        }
        if ($problem = ResponseIntake::problem($data['answers'])) {
            return $this->jsonError($problem, 422);
        }

        $owner = $request->user();
        $submission = ResponseIntake::store(
            $form, $data['answers'], $data['meta'] ?? [],
            claimable: Cache::get($this->uploadsKey($request, $form), []),
            collectedBy: $owner instanceof User && $form->workspace->hasMember($owner) ? $owner->id : null,
            ip: $request->ip(),
            clientId: $data['client_id'] ?? null,
            submittedAt: $submittedAt,
        );

        return (new ResponseResource($submission->load(['collector', 'uploads', 'form.flagGroup'])))
            ->response()->setStatusCode($submission->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Upload a file.
     *
     * One file for a response about to be sent, within the install's file limits; put the `reference` returned in the
     * answer. Only this token's responses to the form can use it, and one no response uses is removed after a day.
     */
    public function upload(Request $request, Form $form): JsonResponse
    {
        $this->authorizeForm($request, $form);
        if ($form->isArchived()) {
            return $this->jsonError(__('This form isn\'t taking responses.'), 409);
        }
        $request->validate(
            ['file' => ['required', 'file', 'max:'.UploadLimits::maxKb(), 'extensions:'.implode(',', UploadLimits::extensions())]],
            ['file.extensions' => __('This kind of file can\'t be uploaded here.')],
        );

        $upload = ResponseIntake::upload($form, $request->file('file'));
        $key = $this->uploadsKey($request, $form);
        Cache::put($key, [...Cache::get($key, []), $upload->hash], now()->addHours(self::UPLOAD_HOURS));

        return response()->json(['data' => [
            'id' => $upload->hash,
            'reference' => $upload->reference(),
            'name' => $upload->name,
            'type' => $upload->type,
            'size' => $upload->size,
        ]], 201);
    }

    /** Whether the form took responses at that moment. */
    private function wasOpen(Form $form, CarbonInterface $at): bool
    {
        return ! $form->isArchived()
            && ! ($form->opens_at && $form->opens_at->gt($at))
            && ! ($form->closes_at && $form->closes_at->lte($at));
    }

    /** Where the uploads this token made to the form wait for a response to claim them. */
    private function uploadsKey(Request $request, Form $form): string
    {
        return "api.uploads.{$request->user()->currentAccessToken()->getKey()}.{$form->hash}";
    }

    /** A form the token may not reach answers as if it didn't exist. */
    private function authorizeForm(Request $request, Form $form): void
    {
        abort_unless($this->access->canRead($request->user(), $form), 404, __('The requested record was not found'));
    }

    /** Registers the routes. */
    public static function routes(): void
    {
        Route::middleware('abilities:'.Abilities::RESPONSES_READ)->group(function () {
            Route::get('/forms/{form}/responses', [self::class, 'index'])->name('forms.responses.index');
            Route::get('/forms/{form}/responses/{response}', [self::class, 'show'])->name('forms.responses.show');
        });
        Route::middleware('abilities:'.Abilities::RESPONSES_WRITE)->group(function () {
            Route::post('/forms/{form}/responses', [self::class, 'store'])->name('forms.responses.store');
            Route::post('/forms/{form}/uploads', [self::class, 'upload'])->name('forms.uploads.store');
        });
    }
}
