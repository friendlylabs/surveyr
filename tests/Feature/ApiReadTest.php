<?php

namespace Tests\Feature;

use App\Enums\SpaceRole;
use App\Enums\WorkspaceRole;
use App\Models\FlagGroup;
use App\Models\Form;
use App\Models\Integration;
use App\Models\Space;
use App\Models\Submission;
use App\Models\Upload;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Api\Abilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ApiReadTest
 *
 * Reading through the API (Api\V2\FormsController, ResponsesController): the forms a token reaches (its person's, or
 * an integration key's chosen ones), one form with its definition, a form's responses (oldest first, since, the
 * responses table's filters, archived), one response with its files as signed links, and the abilities each needs.
 */
class ApiReadTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $owner;

    private Form $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->owner = $this->member();
        $this->form = Form::factory()->in($this->workspace)->ownedBy($this->owner)->create(['title' => 'Water access', 'content' => ['pages' => [['elements' => [
            ['type' => 'text', 'name' => 'village', 'title' => 'Village'],
            ['type' => 'file', 'name' => 'photo', 'title' => 'Photo'],
        ]]]]]);
    }

    /** A workspace member with the given workspace role. */
    private function member(WorkspaceRole $role = WorkspaceRole::Member): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    /** A GET with the plain token, as a fresh request. */
    private function api(string $token, string $url): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($url);
    }

    /** A personal token of the user with these abilities. */
    private function tokenOf(User $user, array $abilities = [Abilities::FORMS_READ, Abilities::RESPONSES_READ]): string
    {
        return $user->createToken('Test', $abilities)->plainTextToken;
    }

    /** A response to the form with these answers, made $daysAgo days ago. */
    private function respond(array $data, int $daysAgo = 0): Submission
    {
        return Submission::factory()->to($this->form)->create(['data' => $data, 'created_at' => now()->subDays($daysAgo)]);
    }

    public function test_a_person_lists_the_forms_they_see_and_reads_one(): void
    {
        $this->respond(['village' => 'Kongwa']);
        Form::factory()->in($this->workspace)->create(['title' => 'Someone else\'s']);
        Form::factory()->in($this->workspace)->ownedBy($this->owner)->create(['title' => 'Old', 'archived_at' => now()]);
        $token = $this->tokenOf($this->owner);

        $this->api($token, route('api.v2.forms.index'))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->form->hash)
            ->assertJsonPath('data.0.status', 'open')
            ->assertJsonPath('data.0.responses_count', 1)
            ->assertJsonMissingPath('data.0.content')
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'total']]);
        $this->api($token, route('api.v2.forms.index', ['archived' => 1]))->assertJsonPath('data.0.title', 'Old');

        $this->api($token, route('api.v2.forms.show', $this->form))->assertOk()
            ->assertJsonPath('data.content.pages.0.elements.0.name', 'village')
            ->assertJsonPath('data.links.responses', route('api.v2.forms.responses.index', $this->form));

        // a form they can't see is "not found", as is another workspace's
        $hidden = Form::factory()->in($this->workspace)->create();
        $this->api($token, route('api.v2.forms.show', $hidden))->assertNotFound();
        $this->api($token, route('api.v2.forms.show', Form::factory()->create()))->assertNotFound();
    }

    public function test_a_space_viewer_and_a_manager_see_what_the_app_shows_them(): void
    {
        $viewer = $this->member();
        $this->form->spaces()->attach(Space::factory()->in($this->workspace)->withMember($viewer, SpaceRole::Viewer)->create());
        Form::factory()->in($this->workspace)->create();

        $this->api($this->tokenOf($viewer), route('api.v2.forms.index'))->assertJsonCount(1, 'data');
        $this->api($this->tokenOf($this->member(WorkspaceRole::Admin)), route('api.v2.forms.index'))->assertJsonCount(2, 'data');
    }

    public function test_an_integration_key_reads_only_its_chosen_forms(): void
    {
        $other = Form::factory()->in($this->workspace)->create();
        $integration = Integration::factory()->in($this->workspace)->create(['all_forms' => false]);
        $integration->forms()->attach($this->form);
        $token = $integration->issueToken()->plainTextToken;

        $this->api($token, route('api.v2.forms.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->form->hash);
        $this->api($token, route('api.v2.forms.show', $other))->assertNotFound();
        $this->api($token, route('api.v2.forms.responses.index', $other))->assertNotFound();
        $this->api($token, route('api.v2.forms.responses.index', $this->form))->assertOk();
    }

    public function test_each_read_needs_its_ability(): void
    {
        $formsOnly = $this->tokenOf($this->owner, [Abilities::FORMS_READ]);
        $this->api($formsOnly, route('api.v2.forms.index'))->assertOk();
        $this->api($formsOnly, route('api.v2.forms.responses.index', $this->form))->assertForbidden();

        $responsesOnly = $this->tokenOf($this->owner, [Abilities::RESPONSES_READ]);
        $this->api($responsesOnly, route('api.v2.forms.index'))->assertForbidden();
        $this->api($responsesOnly, route('api.v2.forms.responses.index', $this->form))->assertOk();
    }

    public function test_responses_come_oldest_first_narrowed_like_the_table(): void
    {
        $old = $this->respond(['village' => 'Bahi'], 10);
        $kongwa = $this->respond(['village' => 'Kongwa'], 2);
        $this->respond(['village' => 'Kongwa'], 1)->forceFill(['archived_at' => now()])->save();
        $token = $this->tokenOf($this->owner);
        $url = fn (array $query = []) => route('api.v2.forms.responses.index', [$this->form, ...$query]);

        $this->api($token, $url())->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $old->hash)
            ->assertJsonPath('data.0.reference', $old->reference)
            ->assertJsonPath('data.1.answers.village', 'Kongwa');
        $this->api($token, $url(['since' => now()->subDays(5)->toIso8601String()]))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $kongwa->hash);
        $this->api($token, $url(['archived' => 1]))->assertJsonCount(1, 'data')->assertJsonPath('data.0.archived', true);
        $this->api($token, $url(['per_page' => 1]))->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);

        // the responses table's filters, as it sends them
        $filters = strtr(base64_encode(json_encode(['rules' => [['question' => 'village', 'operator' => 'contains', 'value' => 'bahi']]])), '+/', '-_');
        $this->api($token, $url(['filters' => $filters]))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $old->hash);
        $this->api($token, $url(['since' => 'not a date']))->assertUnprocessable();
    }

    public function test_one_response_carries_its_flag_collector_and_file_links(): void
    {
        $group = FlagGroup::factory()->in($this->workspace)->create();
        $this->form->flagGroup()->associate($group)->save();
        $response = $this->respond(['village' => 'Kongwa']);
        Storage::fake('local');
        $upload = Upload::factory()->to($this->form)->sentWith($response)->stored()->create();
        $response->forceFill([
            'data' => ['village' => 'Kongwa', 'photo' => [['name' => 'well.png', 'content' => $upload->reference()]]],
            'flag' => 'a1b2c3d4', 'collected_by' => $this->owner->id,
        ])->save();

        $page = $this->api($this->tokenOf($this->owner), route('api.v2.forms.responses.show', [$this->form, $response]))->assertOk()
            ->assertJsonPath('data.flag', ['key' => 'a1b2c3d4', 'label' => 'Verified'])
            ->assertJsonPath('data.collected_by.id', $this->owner->hash)
            ->assertJsonPath('data.answers.photo.0.name', 'well.png');
        $link = $page->json('data.answers.photo.0.content');
        $this->assertStringContainsString('signature=', $link);

        // the link opens the file without a token; a response of another form isn't found under this one
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->get($link)->assertOk();
        $elsewhere = Submission::factory()->to(Form::factory()->in($this->workspace)->ownedBy($this->owner)->create())->create();
        $this->api($this->tokenOf($this->owner), route('api.v2.forms.responses.show', [$this->form, $elsewhere]))->assertNotFound();
    }
}
