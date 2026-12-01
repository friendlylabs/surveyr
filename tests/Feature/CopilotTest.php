<?php

namespace Tests\Feature;

use App\Enums\SpaceRole;
use App\Enums\WorkspaceRole;
use App\Models\Form;
use App\Models\FormAsset;
use App\Models\Space;
use App\Models\User;
use App\Models\Workspace;
use App\Models\Zone;
use App\Models\ZoneSheet;
use App\Support\Copilot\CopilotSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CopilotTest
 *
 * Copilot: the model an admin sets in Admin › Settings › Copilot (checked before it's saved, the key never shown back)
 * and the Creator assistant it powers in the form builder (FormAssistantController, FormAssistant, EditChecker): only
 * while turned on and for editors; the model's edits are checked and problems go back to it; zones and theme images are
 * turned into links on the server; a question for the user comes back with its answers.
 */
class CopilotTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $editor;

    private Form $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->workspace = Workspace::factory()->create();
        $this->editor = User::factory()->create();
        $this->workspace->addMember($this->editor, WorkspaceRole::Member);
        $this->editor->switchWorkspace($this->workspace);
        $space = Space::factory()->in($this->workspace)->withMember($this->editor, SpaceRole::Editor)->create();
        $this->form = Form::factory()->in($this->workspace)->create([
            'content' => ['title' => 'Visits', 'pages' => [['name' => 'page1', 'elements' => [
                ['type' => 'text', 'name' => 'full_name'],
                ['type' => 'text', 'name' => 'email'],
            ]]]],
        ]);
        $this->form->spaces()->attach($space);
    }

    /** Copilot set up with the Creator assistant on. */
    private function turnOn(): void
    {
        Settings::put('copilot.model', 'test-model');
        Settings::put('copilot.key', 'sk-test-key');
        Settings::put('copilot.features', ['creator']);
    }

    /** A small catalogue, shaped as resources/js/surveyjs/catalogue.js builds it. */
    private function catalogue(): array
    {
        $question = ['title', 'name', 'isRequired', 'visibleIf', 'description'];

        return ['types' => [
            'question' => ['kind' => 'question', 'names' => $question, 'props' => [
                ['name' => 'title'], ['name' => 'isRequired', 'type' => 'boolean'], ['name' => 'visibleIf', 'type' => 'condition'],
            ]],
            'text' => ['kind' => 'question', 'names' => [...$question, 'inputType', 'maskType', 'maskSettings'], 'props' => [
                ['name' => 'inputType', 'choices' => ['text', 'email', 'date', 'tel'], 'default' => 'text'],
                ['name' => 'maskType', 'choices' => ['none', 'pattern', 'numeric'], 'default' => 'none'],
                ['name' => 'maskSettings', 'type' => 'masksettings', 'nested' => ['by' => 'maskType', 'classes' => [
                    'pattern' => [['name' => 'pattern']],
                    'numeric' => [['name' => 'precision', 'type' => 'number', 'default' => 2]],
                ]]],
            ]],
            'boolean' => ['kind' => 'question', 'names' => $question, 'props' => []],
            'dropdown' => ['kind' => 'question', 'names' => [...$question, 'choices', 'choicesByUrl', 'showOtherItem', 'otherText', 'showNoneItem'], 'props' => [
                ['name' => 'choices', 'type' => 'itemvalue[]'], ['name' => 'showOtherItem', 'type' => 'boolean'], ['name' => 'showNoneItem', 'type' => 'boolean'],
            ]],
            'geolocation' => ['kind' => 'question', 'names' => [...$question, 'mode'], 'props' => [
                ['name' => 'mode', 'choices' => ['location', 'path', 'shape', 'multigeometry'], 'default' => 'location'],
            ], 'hints' => ['mode picks what is captured']],
            'panel' => ['kind' => 'panel', 'names' => ['name', 'title', 'elements'], 'props' => []],
            'page' => ['kind' => 'page', 'names' => ['name', 'title', 'elements'], 'props' => []],
            'survey' => ['kind' => 'survey', 'names' => ['title', 'description', 'pages', 'showProgressBar'], 'props' => [['name' => 'showProgressBar', 'type' => 'boolean']]],
        ]];
    }

    /** A chat completion that calls one tool. */
    private static function toolCall(string $name, array $arguments, string $content = '', string $id = 'call_1'): array
    {
        return ['choices' => [['message' => [
            'role' => 'assistant',
            'content' => $content,
            'tool_calls' => [['id' => $id, 'type' => 'function', 'function' => ['name' => $name, 'arguments' => json_encode($arguments)]]],
        ]]]];
    }

    /** Fakes the model's answers, in order. */
    private function model(array ...$answers): void
    {
        $sequence = Http::sequence();
        foreach ($answers as $answer) {
            $sequence->push($answer);
        }
        Http::fake(['https://api.openai.com/v1/chat/completions' => $sequence]);
    }

    /** Asks the assistant, as the builder does. */
    private function ask(string $instruction, array $extra = []): TestResponse
    {
        return $this->actingAs($this->editor)->postJson(route('forms.assistant', $this->form), [
            'instruction' => $instruction,
            'content' => $this->form->content,
            'theme' => ['style' => 'classic', 'layout' => 'panels', 'palette' => 'surveyr', 'mode' => 'light', 'font' => 'default'],
            'catalogue' => $this->catalogue(),
            ...$extra,
        ]);
    }

    public function test_admins_save_a_model_once_it_answers_and_the_key_is_never_shown(): void
    {
        $admin = User::factory()->admin()->create();
        $checked = [];
        CopilotSettings::fake(function (array $details) use (&$checked) {
            $checked[] = $details;

            return null;
        });

        $this->actingAs($admin)->postJson(route('admin.settings.copilot'), [
            'copilot_url' => 'https://models.example.org/v1/',
            'copilot_model' => 'small-model',
            'copilot_key' => 'sk-secret-123',
            'copilot_features' => ['creator'],
        ])->assertOk();

        $this->assertSame([['url' => 'https://models.example.org/v1', 'model' => 'small-model', 'key' => 'sk-secret-123']], $checked);
        $this->assertTrue(CopilotSettings::enabled('creator'));
        $this->get(route('admin.settings', ['group' => 'copilot']))->assertOk()->assertSee('small-model')->assertDontSee('sk-secret-123');

        // an empty key keeps the saved one; turning the feature off keeps the model
        $this->postJson(route('admin.settings.copilot'), ['copilot_url' => 'https://models.example.org/v1', 'copilot_model' => 'small-model', 'copilot_key' => ''])->assertOk();
        Settings::forget();
        $this->assertSame('sk-secret-123', CopilotSettings::details()['key']);
        $this->assertFalse(CopilotSettings::enabled('creator'));
    }

    public function test_a_model_that_doesnt_answer_isnt_saved_and_a_feature_needs_a_model(): void
    {
        $admin = User::factory()->admin()->create();
        CopilotSettings::fake(fn () => 'The model\'s service answered 401: bad key');

        $this->actingAs($admin)->postJson(route('admin.settings.copilot'), ['copilot_model' => 'small-model', 'copilot_features' => ['creator']])
            ->assertStatus(422)->assertJsonPath('success', false);
        $this->assertFalse(CopilotSettings::configured());

        // a feature switched on without a model is refused, not quietly turned off; no model and no feature is off
        $this->postJson(route('admin.settings.copilot'), ['copilot_model' => '', 'copilot_features' => ['creator']])
            ->assertStatus(422)->assertJsonValidationErrors(['copilot_model' => 'Enter a model to turn on a Copilot feature.']);
        $this->postJson(route('admin.settings.copilot'), ['copilot_model' => ''])->assertOk();
        $this->assertFalse(CopilotSettings::enabled('creator'));

        $this->actingAs($this->editor)->postJson(route('admin.settings.copilot'), ['copilot_model' => 'x'])->assertForbidden();
    }

    public function test_the_assistant_is_offered_only_while_turned_on_and_only_to_editors(): void
    {
        $this->actingAs($this->editor)->get(route('forms.build', $this->form))->assertOk()->assertDontSee('data-assistant-park', false);
        $this->ask('Add a phone question')->assertNotFound();

        $this->turnOn();
        $this->get(route('forms.build', $this->form))->assertOk()->assertSee('data-assistant-park', false);

        $viewer = User::factory()->create();
        $this->workspace->addMember($viewer, WorkspaceRole::Member);
        $viewer->switchWorkspace($this->workspace);
        $this->form->spaces->first()->addMember($viewer, SpaceRole::Viewer);
        $this->actingAs($viewer)->postJson(route('forms.assistant', $this->form), ['instruction' => 'x', 'catalogue' => $this->catalogue()])->assertForbidden();
    }

    public function test_the_model_gets_the_fixed_prompt_first_and_its_edits_come_back_checked(): void
    {
        $this->turnOn();
        $this->model(
            self::toolCall('submit_operations', ['operations' => [
                ['op' => 'add_question', 'page_name' => 'page1', 'before_question_name' => 'email', 'spec' => ['type' => 'boolean', 'name' => 'wants_contact', 'title' => 'Contact you?']],
                ['op' => 'update_question', 'name' => 'email', 'patch' => ['visibleIf' => '{wants_contact} = true']],
            ]], 'Added a consent question before the email.'),
        );

        $this->ask('before the email ask if they want to be contacted, only show email if yes')->assertOk()
            ->assertJsonPath('message', 'Added a consent question before the email.')
            ->assertJsonPath('operations.0.spec.name', 'wants_contact')
            ->assertJsonPath('operations.1.patch.visibleIf', '{wants_contact} = true')
            ->assertJsonPath('theme', null);

        Http::assertSent(function (Request $request) {
            $messages = $request['messages'];
            $last = $messages[count($messages) - 1]['content'];

            return $request->hasHeader('Authorization', 'Bearer sk-test-key')
                && $request['model'] === 'test-model'
                && $messages[0]['role'] === 'system' && str_starts_with($messages[0]['content'], 'You edit forms in a SurveyJS form builder')
                // an open-ended request ("I'm not sure what to build") is a question for the user, not a guess
                && str_contains($messages[0]['content'], 'the user doesn\'t know what they want or asks for ideas')
                && str_contains($last, 'FORM_OUTLINE: ')
                && str_contains($last, '"name":"email"')
                && collect($request['tools'])->pluck('function.name')->all() === ['read_question', 'describe_type', 'describe_zone', 'submit_operations', 'ask_user'];
        });
    }

    public function test_problems_go_back_to_the_model_until_it_fixes_them(): void
    {
        $this->turnOn();
        $this->model(
            // an unknown property, a name already taken, a condition naming nothing, a custom type not looked up
            self::toolCall('submit_operations', ['operations' => [
                ['op' => 'update_question', 'name' => 'email', 'patch' => ['inputMask' => '999']],
                ['op' => 'add_question', 'page_name' => 'page1', 'spec' => ['type' => 'text', 'name' => 'full_name']],
                ['op' => 'update_question', 'name' => 'full_name', 'patch' => ['visibleIf' => '{nothing} = 1']],
                ['op' => 'add_question', 'page_name' => 'page1', 'spec' => ['type' => 'geolocation', 'name' => 'site']],
            ]]),
            self::toolCall('describe_type', ['types' => ['text', 'geolocation']], '', 'call_2'),
            self::toolCall('submit_operations', ['operations' => [
                ['op' => 'update_question', 'name' => 'email', 'patch' => ['maskType' => 'pattern', 'maskSettings' => ['pattern' => '+999 999']]],
                ['op' => 'add_question', 'spec' => ['type' => 'geolocation', 'name' => 'site', 'mode' => 'path']],
            ]], 'Masked the email and added a map.', 'call_3'),
        );

        $this->ask('fix things')->assertOk()
            ->assertJsonPath('operations.0.patch.maskType', 'pattern')
            // a form with one page: the page is filled in
            ->assertJsonPath('operations.1.page_name', 'page1');

        $recorded = Http::recorded();
        $problems = json_decode(collect($recorded[1][0]['messages'])->last()['content'], true)['problems'];
        $this->assertStringContainsString('no property "inputMask"; input masks are maskType with maskSettings', $problems[0]);
        $this->assertStringContainsString('"full_name" already exists', $problems[1]);
        $this->assertStringContainsString('{nothing} isn\'t a question', $problems[2]);
        $this->assertStringContainsString('describe_type("geolocation")', $problems[3]);
        // describe_type answers from the catalogue
        $described = collect($recorded[2][0]['messages'])->last()['content'];
        $this->assertStringContainsString('maskSettings, by maskType:', $described);
        $this->assertStringContainsString('mode(location|path|shape|multigeometry)=location', $described);
    }

    public function test_other_and_none_are_built_in_items_not_plain_choices(): void
    {
        $this->turnOn();
        $this->model(
            self::toolCall('submit_operations', ['message' => 'Added the school type.', 'operations' => [
                ['op' => 'add_question', 'page_name' => 'page1', 'spec' => ['type' => 'dropdown', 'name' => 'school_type', 'choices' => ['Primary', 'Secondary', ['value' => 'other', 'text' => 'Other (describe)'], 'None']]],
            ]]),
            self::toolCall('submit_operations', ['message' => 'Added the school type.', 'operations' => [
                ['op' => 'add_question', 'page_name' => 'page1', 'spec' => ['type' => 'dropdown', 'name' => 'school_type', 'choices' => ['Primary', 'Secondary'], 'showOtherItem' => true, 'showNoneItem' => true]],
            ]], '', 'call_2'),
        );

        $this->ask('add a school type question')->assertOk()->assertJsonPath('operations.0.spec.showOtherItem', true);

        $problems = json_decode(collect(Http::recorded()[1][0]['messages'])->last()['content'], true)['problems'];
        $this->assertStringContainsString('"Other (describe)" is a built-in item: drop the choice and set showOtherItem: true', $problems[0]);
        $this->assertStringContainsString('"None" is a built-in item: drop the choice and set showNoneItem: true', $problems[1]);
    }

    public function test_zones_are_listed_and_use_zone_becomes_the_choices_link(): void
    {
        $this->turnOn();
        $zone = Zone::factory()->in($this->workspace)->create(['name' => 'Schools']);
        ZoneSheet::factory()->for($zone)->columns(['Region', 'School'])->create(['name' => 'Tanzania']);
        $content = $this->form->content;
        $content['pages'][0]['elements'][] = ['type' => 'dropdown', 'name' => 'region'];
        $content['pages'][0]['elements'][] = ['type' => 'dropdown', 'name' => 'school'];
        $this->form->update(['content' => $content]);

        // the sentence as the tool's message field, the message text left empty (as models often do)
        $this->model(self::toolCall('submit_operations', ['message' => 'Region and school now come from your Schools zone.', 'operations' => [
            ['op' => 'use_zone', 'name' => 'region', 'zone' => 'Schools', 'sheet' => 'Tanzania', 'unique' => 'Region'],
            ['op' => 'use_zone', 'name' => 'school', 'zone' => 'schools', 'sheet' => 'Tanzania', 'value_column' => 'School', 'match_answer' => 'region', 'match_column' => 'Region', 'sort_by' => 'School'],
        ]]));

        $this->ask('region and school from our list')->assertOk()
            ->assertJsonPath('message', 'Region and school now come from your Schools zone.')
            ->assertJsonPath('operations.0.patch.choicesByUrl', ['url' => $zone->publicUrl().'?sheet=Tanzania&distinct=Region', 'path' => 'values', 'valueName' => '', 'titleName' => ''])
            ->assertJsonPath('operations.1.patch.choicesByUrl.url', $zone->publicUrl().'?sheet=Tanzania&search={region}&column=Region&sort_by=School&sort_order=asc')
            ->assertJsonPath('operations.1.patch.choicesByUrl.titleName', 'School');

        Http::assertSent(fn (Request $request) => str_contains(collect($request['messages'])->last()['content'], "ZONES:\nSchools: Tanzania [Region, School]"));
    }

    public function test_theme_changes_need_the_theme_looked_up_and_use_the_forms_own_images(): void
    {
        $this->turnOn();
        $asset = FormAsset::factory()->of($this->form)->create(['name' => 'field.jpg', 'type' => 'image/jpeg']);
        $this->model(
            self::toolCall('submit_operations', ['operations' => [['op' => 'update_theme', 'patch' => ['palette' => 'ocean']]]]),
            self::toolCall('describe_type', ['types' => ['theme']], '', 'call_2'),
            self::toolCall('submit_operations', ['operations' => [['op' => 'update_theme', 'patch' => ['palette' => 'ocean', 'backgroundImage' => 'elsewhere.png']]]], '', 'call_3'),
            self::toolCall('submit_operations', ['operations' => [['op' => 'update_theme', 'patch' => ['palette' => 'ocean', 'style' => 'soft', 'backgroundImage' => 'field.jpg', 'backgroundPlacement' => 'left']]]], 'Gave it a calm blue look.', 'call_4'),
        );

        $this->ask('make it look calm, use the field photo')->assertOk()
            ->assertJsonPath('operations', [])
            ->assertJsonPath('theme.palette', 'ocean')
            ->assertJsonPath('theme.style', 'soft')
            ->assertJsonPath('theme.backgroundImage', $asset->url())
            ->assertJsonPath('theme.backgroundPlacement', 'left');

        $recorded = Http::recorded();
        $this->assertStringContainsString('call describe_type \"theme\" before update_theme', collect($recorded[1][0]['messages'])->last()['content']);
        $this->assertStringContainsString('isn\'t one of the form\'s uploads (field.jpg)', collect($recorded[3][0]['messages'])->last()['content']);
        Http::assertSent(fn (Request $request) => str_contains($request['messages'][1]['content'] ?? '', 'uploads: field.jpg'));
    }

    public function test_a_question_for_the_user_comes_back_with_its_answers(): void
    {
        $this->turnOn();
        $this->model(
            self::toolCall('ask_user', ['question' => 'Proceed?', 'options' => [['label' => 'Yes'], ['label' => 'No']]]),
            self::toolCall('ask_user', [
                'question' => 'Which list should School use?',
                'options' => [['label' => 'Tanzania sheet'], ['label' => 'Kenya sheet', 'description' => 'Schools in Kenya']],
                'operations' => [['op' => 'update_document', 'patch' => ['title' => 'Attendance']]],
            ], 'Renamed the form.', 'call_2'),
        );

        $this->ask('make an attendance form')->assertOk()
            ->assertJsonPath('question', 'Which list should School use?')
            ->assertJsonPath('options.1', ['label' => 'Kenya sheet', 'description' => 'Schools in Kenya', 'recommended' => false])
            ->assertJsonPath('multiple', false)
            ->assertJsonPath('operations.0.patch.title', 'Attendance');

        $this->assertStringContainsString('don\'t ask for a go-ahead', collect(Http::recorded()[1][0]['messages'])->last()['content']);
    }

    public function test_asked_for_a_form_it_can_offer_a_checklist_of_questions_with_its_picks_ticked(): void
    {
        $this->turnOn();
        $suggestions = array_map(fn ($label) => ['label' => $label, 'description' => 'how it\'s answered'], ['School name', 'Location', 'Photo', 'Head teacher', 'Enrolment', 'Visit date']);
        $suggestions[0]['recommended'] = true;
        $suggestions[1]['recommended'] = true;
        $this->model(
            // six answers to pick just one from: too many
            self::toolCall('ask_user', ['message' => 'Let\'s choose what it collects.', 'question' => 'What should the form collect?', 'options' => $suggestions]),
            self::toolCall('ask_user', ['message' => 'Let\'s choose what it collects.', 'question' => 'What should the form collect?', 'options' => $suggestions, 'multiple' => true], '', 'call_2'),
        );

        $this->ask('create a school mapping form')->assertOk()
            ->assertJsonPath('multiple', true)
            ->assertJsonCount(6, 'options')
            ->assertJsonPath('options.1', ['label' => 'Location', 'description' => 'how it\'s answered', 'recommended' => true])
            ->assertJsonPath('options.2.recommended', false)
            ->assertJsonPath('message', 'Let\'s choose what it collects.');

        $this->assertStringContainsString('give 2 to 4 options', collect(Http::recorded()[1][0]['messages'])->last()['content']);
        Http::assertSent(fn (Request $request) => str_contains($request['messages'][0]['content'], 'help them choose. Ask (ask_user, multiple true)'));
    }

    public function test_a_question_may_not_offer_other_as_the_user_can_type_their_own_answer(): void
    {
        $this->turnOn();
        $this->model(
            self::toolCall('ask_user', ['question' => 'What kind of form?', 'options' => [['label' => 'Feedback form'], ['label' => 'Other', 'description' => 'Something else']]]),
            self::toolCall('ask_user', ['question' => 'What kind of form?', 'options' => [['label' => 'Feedback form'], ['label' => 'Registration form']]], 'Let\'s pick a starting point.', 'call_2'),
        );

        $this->ask('not sure what to build')->assertOk()->assertJsonPath('options.1.label', 'Registration form');
        $this->assertStringContainsString('don\'t offer \"Other\"', collect(Http::recorded()[1][0]['messages'])->last()['content']);
    }

    public function test_the_service_failing_is_reported(): void
    {
        $this->turnOn();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Rate limit reached']], 429)]);

        $this->ask('anything')->assertStatus(502)->assertJsonPath('message', 'The model\'s service answered 429: Rate limit reached');
    }
}
