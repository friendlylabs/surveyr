<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Models\FormAsset;
use App\Models\Zone;
use App\Support\AssetStorage;
use App\Support\Audit;
use App\Support\Copilot\CopilotSettings;
use App\Support\FormContent;
use App\Support\FormTheme;
use App\Support\UploadLimits;
use App\Support\Zones\ZoneFeed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * FormBuilderController
 *
 * The form builder (SurveyJS Creator) and its autosave, plus a preview of the form as respondents see it. Editing
 * follows FormPolicy::update; anyone who can see the form can preview it.
 */
class FormBuilderController extends Controller
{
    /** The builder. */
    public function edit(Form $form): View
    {
        Gate::authorize('update', $form);

        $this->form = $form;
        // the workspace's zones with a public link, for choices from a zone (pages/zone-choices.js): each sheet's
        // columns by the names the link gives them; no rows
        $this->zones = Zone::query()->where('is_public', true)->with('sheets')->orderBy('name')->get()
            ->map(fn (Zone $zone) => [
                'name' => $zone->name,
                'url' => $zone->publicUrl(),
                'sheets' => $zone->sheets->map(fn ($sheet) => ['name' => $sheet->name, 'columns' => array_column(ZoneFeed::columns($sheet), 'name')])->values(),
            ])->values();
        // the Creator assistant's chat, while an admin has it on (Admin › Settings › Copilot)
        $this->assistantUrl = CopilotSettings::enabled('creator') ? route('forms.assistant', $form) : null;

        return view('app.forms.build', $this->data);
    }

    /** The form as respondents see it; nothing is saved. */
    public function preview(Form $form): View
    {
        Gate::authorize('view', $form);

        $this->form = $form;

        return view('app.forms.preview', $this->data);
    }

    /**
     * Autosave: stores the builder's definition when the revision it loaded is still the latest, so one editor
     * can't silently overwrite another's changes (409 with the latest revision instead). The survey's title becomes
     * the form's title, so the list follows the builder.
     */
    public function save(Request $request, Form $form): JsonResponse
    {
        Gate::authorize('update', $form);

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

            return $this->jsonError(__('Someone else saved changes to this form. Reload to see them before you carry on.'), 409);
        }

        Audit::recordOnce('form.design_changed', $saved);
        $this->revision = $saved->revision;
        $this->title = $saved->title;

        return $this->jsonSuccess(__('Saved'));
    }

    /**
     * Saves the theme picked in the builder (FormTheme: style, layout, palette or colour, mode, font, background, header)
     * and answers with it as stored. Images from another form the user can view (a pasted theme) are copied into this
     * form first, once the other choices pass, so a refused theme copies nothing.
     */
    public function saveTheme(Request $request, Form $form): JsonResponse
    {
        Gate::authorize('update', $form);

        $rules = FormTheme::rules($form);
        $messages = [
            'backgroundImage.starts_with' => __('Upload the background image here.'),
            'color.regex' => __('Use a colour like #19b394.'),
            'headerImage.starts_with' => __('Upload the header image here.'),
            'headerColor.regex' => __('Use a colour like #19b394.'),
            'backgroundColor.regex' => __('Use a colour like #19b394.'),
        ];

        $choices = $request->validate(array_diff_key($rules, array_flip(FormTheme::IMAGE_KEYS)), $messages)
            + $request->only(FormTheme::IMAGE_KEYS);
        $choices = FormTheme::adoptImages($form, $choices, fn (Form $source): bool => Gate::allows('view', $source));
        Validator::make($choices, array_intersect_key($rules, array_flip(FormTheme::IMAGE_KEYS)), $messages)->validate();

        $form->theme = FormTheme::clean($choices);
        $form->save();

        Audit::recordOnce('form.design_changed', $form);
        $this->theme = $form->theme;

        return $this->jsonSuccess(__('Theme saved'));
    }

    /**
     * Stores an image for the form (a logo, a background, a picture in a question) in the public asset storage
     * (AssetStorage), so it isn't written into the form as text; answers with its stable address (FormAsset::url), up to
     * the install's largest image (UploadLimits). SVG is refused: it can carry scripts.
     */
    public function uploadAsset(Request $request, Form $form): JsonResponse
    {
        Gate::authorize('update', $form);

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:'.UploadLimits::assetMaxKb()],
        ]);
        $file = $request->file('file');

        $disk = AssetStorage::active();
        $path = 'forms/'.$form->hash.'/'.Str::random(40).'.'.($file->extension() ?: 'png');
        AssetStorage::disk($disk)->putFileAs(dirname($path), $file, basename($path));

        $asset = new FormAsset([
            'disk' => $disk,
            'path' => $path,
            'name' => Str::limit($file->getClientOriginalName() ?: 'image', 250, ''),
            'type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);
        $asset->workspace_id = $form->workspace_id;
        $asset->form()->associate($form)->save();
        $this->url = $asset->url();

        return $this->jsonSuccess(__('Image uploaded'));
    }

    /** Registers the builder routes (inside the forms prefix). */
    public static function routes(): void
    {
        Route::get('/{form}/build', [self::class, 'edit'])->name('forms.build');
        Route::post('/{form}/build', [self::class, 'save'])->name('forms.build.save');
        Route::get('/{form}/preview', [self::class, 'preview'])->name('forms.preview');
        Route::post('/{form}/theme', [self::class, 'saveTheme'])->name('forms.theme');
        Route::post('/{form}/assets', [self::class, 'uploadAsset'])->name('forms.assets');
    }
}
