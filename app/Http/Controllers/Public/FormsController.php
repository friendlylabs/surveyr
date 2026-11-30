<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Support\ResponseIntake;
use App\Support\UploadLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * FormsController (public)
 *
 * The form as respondents reach it, at /form/{hash}, signed in or not: the form in its theme while it's open, or a page
 * saying why it isn't (archived, not open yet, closed); a form with an access code asks for it first, once per
 * browser session. Sending it stores a Submission. Files, signatures and recordings are uploaded as they're made, to
 * private storage (FileStorage); the answer refers to each as "upload:{hash}", and sending the response claims those
 * this browser uploaded. An answer holding a file as text (a data URL) is refused: nothing is kept that way. The form's
 * webhook, if it has one, is told about each response (Webhooks).
 */
class FormsController extends Controller
{
    /** How long the link previewing a file just uploaded works, in minutes. */
    const PREVIEW_MINUTES = 60;

    /** The form, or why it can't be filled in. */
    public function show(Request $request, Form $form): View
    {
        $this->form = $form;
        $this->state = $this->state($request, $form);

        return view('public.forms.show', $this->data);
    }

    /** Checks the access code; the right one opens the form for the rest of the browser session. */
    public function unlock(Request $request, Form $form): RedirectResponse
    {
        $code = (string) $request->input('access_code');

        if (! $form->access_code || ! hash_equals($form->access_code, $code)) {
            return back()->withErrors(['access_code' => __('That code isn\'t right. Check it and try again.')]);
        }

        $request->session()->put($this->sessionKey($form), true);

        return redirect()->route('public.forms.show', $form);
    }

    /** Stores a response while the form is open (and unlocked); the page shows SurveyJS's thank-you or redirect. */
    public function submit(Request $request, Form $form): JsonResponse
    {
        $state = $this->state($request, $form);
        if ($state !== 'open') {
            return $this->jsonError($state === 'locked' ? __('Enter the access code first.') : __('This form isn\'t taking responses.'), 403);
        }

        $data = $request->validate([
            'data' => ['present', 'array'],
            'meta' => ['nullable', 'array'],
            'meta.locale' => ['nullable', 'string', 'max:10'],
            'meta.seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($problem = ResponseIntake::problem($data['data'])) {
            return $this->jsonError($problem, 422);
        }

        // staff collecting the form (signed in, in its workspace) are recorded; respondents stay anonymous
        $user = $request->user();
        ResponseIntake::store(
            $form, $data['data'], $data['meta'] ?? [],
            claimable: (array) $request->session()->get($this->uploadsKey($form), []),
            collectedBy: $user && $form->workspace->hasMember($user) ? $user->id : null,
            ip: $request->ip(),
        );
        $request->session()->forget($this->uploadsKey($form));

        return $this->jsonSuccess(__('Response sent'));
    }

    /**
     * Takes one file for a file question while the form is open (SurveyJS uploads each as it's picked): kept privately
     * in the active storage, it belongs to no response until one is sent from this browser. Returns how the answer
     * refers to it and a link to preview it that works for an hour.
     */
    public function upload(Request $request, Form $form): JsonResponse
    {
        $state = $this->state($request, $form);
        if ($state !== 'open') {
            return $this->jsonError($state === 'locked' ? __('Enter the access code first.') : __('This form isn\'t taking responses.'), 403);
        }

        // the install's largest file and kinds of file (UploadLimits); types that could run are never among them
        $request->validate(
            ['file' => ['required', 'file', 'max:'.UploadLimits::maxKb(), 'extensions:'.implode(',', UploadLimits::extensions())]],
            ['file.extensions' => __('This kind of file can\'t be uploaded here.')],
        );
        $upload = ResponseIntake::upload($form, $request->file('file'));
        $request->session()->push($this->uploadsKey($form), $upload->hash);

        $this->data = [];
        $this->content = $upload->reference();
        $this->preview = URL::temporarySignedRoute('files.upload', now()->addMinutes(self::PREVIEW_MINUTES), ['upload' => $upload->hash]);

        return $this->jsonSuccess(__('File uploaded'));
    }

    /** Where the session keeps the uploads this browser made to the form, until a response claims them. */
    private function uploadsKey(Form $form): string
    {
        return "forms.uploads.{$form->hash}";
    }

    /** open, locked (waiting for the access code), scheduled, closed or archived. */
    private function state(Request $request, Form $form): string
    {
        $status = $form->status();
        if ($status !== 'open') {
            return $status;
        }

        return $form->access_code && ! $request->session()->get($this->sessionKey($form)) ? 'locked' : 'open';
    }

    /** Where the session remembers that the form was unlocked. */
    private function sessionKey(Form $form): string
    {
        return "forms.unlocked.{$form->hash}";
    }

    /** Registers the public form routes (inside the /form prefix, routes/web.php). */
    public static function routes(): void
    {
        Route::get('/{form}', [self::class, 'show'])->name('public.forms.show');
        Route::post('/{form}/unlock', [self::class, 'unlock'])->middleware('throttle:10,1')->name('public.forms.unlock');
        Route::post('/{form}', [self::class, 'submit'])->middleware('throttle:30,1')->name('public.forms.submit');
        Route::post('/{form}/uploads', [self::class, 'upload'])->middleware('throttle:60,1')->name('public.forms.upload');
    }
}
