<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Form;
use App\Support\Copilot\Catalogue;
use App\Support\Copilot\ChatClient;
use App\Support\Copilot\CopilotSettings;
use App\Support\Copilot\FormAssistant;
use App\Support\FormContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * FormAssistantController
 *
 * The Creator assistant (Copilot): the form builder's chat sends an instruction with the form as the builder has it, the
 * builder's type catalogue and the earlier turns; the answer is a sentence plus the checked edits (or one question for
 * the user) that the builder applies in the Creator, so they're saved by its normal autosave. Only while an admin has
 * turned the Creator assistant on (Admin › Settings › Copilot), for those who can edit the form.
 */
class FormAssistantController extends Controller
{
    /** Runs one instruction. */
    public function ask(Request $request, Form $form): JsonResponse
    {
        Gate::authorize('update', $form);
        abort_unless(CopilotSettings::enabled('creator'), 404);

        $input = $request->validate([
            'instruction' => ['required', 'string', 'max:4000'],
            'history' => ['nullable', 'array', 'max:40'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.text' => ['required', 'string', 'max:8000'],
            'content' => ['nullable', 'array'],
            'theme' => ['nullable', 'array'],
            'catalogue' => ['required', 'array'],
        ]);

        $content = $input['content'] ?? [];
        if ($problem = FormContent::problem($content)) {
            return $this->jsonError($problem, 422);
        }

        $assistant = new FormAssistant(
            $form,
            $content,
            $input['theme'] ?? ($form->theme ?: []),
            Catalogue::from($input['catalogue']),
            new ChatClient(CopilotSettings::details()),
        );
        $result = $assistant->run($input['instruction'], $input['history'] ?? []);

        if (isset($result['error'])) {
            return $this->jsonError($result['error'], 502);
        }

        foreach ($result as $key => $value) {
            $this->{$key} = $value;
        }

        return $this->jsonSuccess($result['message']);
    }

    /** Registers the assistant's route (inside the forms prefix). */
    public static function routes(): void
    {
        Route::post('/{form}/assistant', [self::class, 'ask'])->middleware('throttle:30,1')->name('forms.assistant');
    }
}
