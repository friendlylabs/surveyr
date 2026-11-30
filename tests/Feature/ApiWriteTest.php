<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Form;
use App\Models\Integration;
use App\Models\Submission;
use App\Models\Upload;
use App\Models\User;
use App\Models\Workspace;
use App\Models\Zone;
use App\Models\ZoneRow;
use App\Models\ZoneSheet;
use App\Support\Api\Abilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ApiWriteTest
 *
 * Writing through the API: sending responses (Api\V2\ResponsesController: files uploaded first and claimed by the
 * token that uploaded them, safe to repeat with a client id, offline ones taken if the form was open then), managing
 * forms (Api\V2\FormsController: making, settings, the definition against its revision, archiving), and zones
 * (Api\V2\ZonesController: reading sheets and rows, applying ops, the changes since a version).
 */
class ApiWriteTest extends TestCase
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
            ['type' => 'text', 'name' => 'village'],
            ['type' => 'file', 'name' => 'photo'],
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

    /** A personal token of the user with these abilities. */
    private function tokenOf(User $user, array $abilities): string
    {
        return $user->createToken('Test', $abilities)->plainTextToken;
    }

    /** A request with the plain token, as a fresh request. */
    private function api(string $token, string $method, string $url, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($method, $url, $data);
    }

    public function test_a_response_is_sent_with_its_file_and_sending_it_again_stores_it_once(): void
    {
        $token = $this->tokenOf($this->owner, [Abilities::RESPONSES_WRITE]);

        $this->app['auth']->forgetGuards();
        $upload = $this->withToken($token)->post(route('api.v2.forms.uploads.store', $this->form), ['file' => UploadedFile::fake()->image('well.png')], ['Accept' => 'application/json'])
            ->assertCreated()->json('data');
        $this->assertSame('upload:'.$upload['id'], $upload['reference']);

        $response = ['client_id' => 'device-1:42', 'answers' => ['village' => 'Moshi', 'photo' => [['name' => 'well.png', 'type' => 'image/png', 'content' => $upload['reference']]]]];
        $sent = $this->api($token, 'POST', route('api.v2.forms.responses.store', $this->form), $response)
            ->assertCreated()->assertJsonPath('data.client_id', 'device-1:42')->assertJsonPath('data.collected_by.id', $this->owner->hash);
        $this->assertStringContainsString('/files/', $sent->json('data.answers.photo.0.content'));

        $submission = Submission::sole();
        $this->assertSame($submission->id, Upload::sole()->submission_id);

        // a retry after a lost reply gets the same response back
        $this->api($token, 'POST', route('api.v2.forms.responses.store', $this->form), $response)
            ->assertOk()->assertJsonPath('data.id', $submission->hash);
        $this->assertSame(1, Submission::count());
    }

    public function test_a_token_claims_only_its_own_uploads_and_never_files_as_text(): void
    {
        $other = $this->tokenOf($this->member(WorkspaceRole::Admin), [Abilities::RESPONSES_WRITE]);
        $this->app['auth']->forgetGuards();
        $theirs = $this->withToken($other)->post(route('api.v2.forms.uploads.store', $this->form), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->json('data.reference');

        $token = $this->tokenOf($this->owner, [Abilities::RESPONSES_WRITE]);
        $this->api($token, 'POST', route('api.v2.forms.responses.store', $this->form), ['answers' => ['photo' => [['name' => 'a.pdf', 'content' => $theirs]]]])
            ->assertCreated()->assertJsonPath('data.answers.photo', []);
        $this->assertNull(Upload::sole()->submission_id);

        $this->api($token, 'POST', route('api.v2.forms.responses.store', $this->form), ['answers' => ['photo' => [['content' => 'data:image/png;base64,AAAA']]]])
            ->assertUnprocessable();
    }

    public function test_offline_responses_count_when_the_form_was_open_then(): void
    {
        $token = $this->tokenOf($this->owner, [Abilities::RESPONSES_WRITE]);
        $this->form->update(['closes_at' => now()->subDay()]);

        $this->api($token, 'POST', route('api.v2.forms.responses.store', $this->form), ['answers' => ['village' => 'Late']])->assertStatus(409);
        $this->api($token, 'POST', route('api.v2.forms.responses.store', $this->form), ['answers' => ['village' => 'Arusha'], 'submitted_at' => now()->subDays(2)->toIso8601String()])
            ->assertCreated();
        $this->assertTrue(Submission::sole()->created_at->isSameDay(now()->subDays(2)));

        $this->api($token, 'POST', route('api.v2.forms.responses.store', $this->form), ['answers' => [], 'submitted_at' => now()->addHour()->toIso8601String()])
            ->assertJsonValidationErrors('submitted_at');
    }

    public function test_sending_needs_the_ability_and_a_reachable_form(): void
    {
        $this->api($this->tokenOf($this->owner, [Abilities::RESPONSES_READ]), 'POST', route('api.v2.forms.responses.store', $this->form), ['answers' => []])->assertForbidden();

        $integration = Integration::factory()->in($this->workspace)->can(Abilities::RESPONSES_WRITE)->create(['all_forms' => false]);
        $key = $integration->issueToken()->plainTextToken;
        $this->api($key, 'POST', route('api.v2.forms.responses.store', $this->form), ['answers' => []])->assertNotFound();

        $integration->forms()->attach($this->form);
        $this->api($key, 'POST', route('api.v2.forms.responses.store', $this->form), ['answers' => ['village' => 'Tanga']])
            ->assertCreated()->assertJsonPath('data.collected_by', null);
    }

    public function test_a_form_is_made_and_its_settings_changed(): void
    {
        $token = $this->tokenOf($this->owner, [Abilities::FORMS_WRITE]);

        $made = $this->api($token, 'POST', route('api.v2.forms.store'), ['title' => 'Clinic visits', 'description' => 'Weekly'])
            ->assertCreated()->assertJsonPath('data.title', 'Clinic visits')->assertJsonPath('data.revision', 0)->json('data');
        $form = Form::where('hash', $made['id'])->sole();
        $this->assertSame($this->owner->id, $form->user_id);
        $this->assertSame('Clinic visits', $form->content['title']);

        $this->api($token, 'PATCH', route('api.v2.forms.update', $form), [
            'title' => 'Clinic visits 2026', 'closes_at' => now()->addMonth()->toIso8601String(), 'access_code' => 'secret1', 'redirect_url' => 'https://example.org/thanks',
        ])->assertOk()->assertJsonPath('data.title', 'Clinic visits 2026')->assertJsonPath('data.description', 'Weekly');
        $form->refresh();
        $this->assertSame('secret1', $form->access_code);
        $this->assertSame('Clinic visits 2026', $form->content['title']);
        $this->assertSame('https://example.org/thanks', $form->content['navigateToUrl']);

        $this->api($token, 'PATCH', route('api.v2.forms.update', $form), ['opens_at' => now()->addYear()->toIso8601String()])->assertJsonValidationErrors('closes_at');
    }

    public function test_the_definition_saves_only_against_the_latest_revision(): void
    {
        $token = $this->tokenOf($this->owner, [Abilities::FORMS_WRITE]);
        $content = ['title' => 'Water access v2', 'pages' => [['name' => 'page1', 'elements' => [['type' => 'text', 'name' => 'district']]]]];

        $this->api($token, 'PUT', route('api.v2.forms.content.update', $this->form), ['content' => $content, 'revision' => 0])
            ->assertOk()->assertJsonPath('data.revision', 1)->assertJsonPath('data.title', 'Water access v2');

        $this->api($token, 'PUT', route('api.v2.forms.content.update', $this->form), ['content' => $content, 'revision' => 0])
            ->assertStatus(409)->assertJsonPath('revision', 1);
    }

    public function test_forms_are_archived_and_restored_by_those_who_manage_them(): void
    {
        $token = $this->tokenOf($this->owner, [Abilities::FORMS_WRITE]);
        $this->api($token, 'POST', route('api.v2.forms.archive', $this->form))->assertOk()->assertJsonPath('data.status', 'archived');
        $this->api($token, 'POST', route('api.v2.forms.restore', $this->form))->assertOk()->assertJsonPath('data.status', 'open');

        // a collaborator edits the form but doesn't archive it
        $collaborator = $this->member();
        $this->form->collaborators()->attach($collaborator);
        $theirs = $this->tokenOf($collaborator, [Abilities::FORMS_WRITE]);
        $this->api($theirs, 'PATCH', route('api.v2.forms.update', $this->form), ['description' => 'Shared'])->assertOk();
        $this->api($theirs, 'POST', route('api.v2.forms.archive', $this->form))->assertForbidden();
        $this->api($this->tokenOf($this->member(), [Abilities::FORMS_WRITE]), 'POST', route('api.v2.forms.archive', $this->form))->assertNotFound();
        $this->api($this->tokenOf($this->owner, [Abilities::FORMS_READ]), 'POST', route('api.v2.forms.archive', $this->form))->assertForbidden();
    }

    public function test_an_integration_key_makes_forms_it_then_reaches(): void
    {
        $admin = $this->member(WorkspaceRole::Admin);
        $integration = Integration::factory()->in($this->workspace)->by($admin)->can(Abilities::FORMS_READ, Abilities::FORMS_WRITE)->create(['all_forms' => false]);
        $key = $integration->issueToken()->plainTextToken;

        $id = $this->api($key, 'POST', route('api.v2.forms.store'), ['title' => 'Synced'])->assertCreated()->json('data.id');
        $this->assertSame($admin->id, Form::where('hash', $id)->value('user_id'));
        $this->api($key, 'GET', route('api.v2.forms.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);

        // without a maker to own them, it makes none
        $integration->forceFill(['user_id' => null])->save();
        $this->api($key, 'POST', route('api.v2.forms.store'), ['title' => 'Orphan'])->assertForbidden();
    }

    public function test_zones_are_read_and_changed_with_conflicts_reported(): void
    {
        $zone = Zone::factory()->in($this->workspace)->by($this->owner)->create();
        $sheet = ZoneSheet::factory()->for($zone)->create(['columns' => [['key' => 'name0001', 'name' => 'Name', 'type' => 'text', 'public' => true]]]);
        $row = ZoneRow::factory()->for($sheet, 'sheet')->create(['position' => 1, 'cells' => ['name0001' => 'Moshi']]);
        $token = $this->tokenOf($this->owner, [Abilities::ZONES_READ, Abilities::ZONES_WRITE]);

        $this->api($token, 'GET', route('api.v2.zones.index'))->assertOk()->assertJsonPath('data.0.id', $zone->hash);
        $this->api($token, 'GET', route('api.v2.zones.show', $zone))->assertJsonPath('data.sheets.0.columns.0.key', 'name0001')->assertJsonPath('data.sheets.0.rows_count', 1);
        $this->api($token, 'GET', route('api.v2.zones.rows', [$zone, $sheet->hash]))->assertJsonPath('data.0.cells.name0001', 'Moshi')->assertJsonPath('version', 1);

        $this->api($token, 'POST', route('api.v2.zones.changes.store', $zone), ['ops' => [
            ['op' => 'set', 'sheet' => $sheet->hash, 'row' => $row->hash, 'col' => 'name0001', 'value' => 'Arusha', 'previous' => 'Moshi'],
            ['op' => 'set', 'sheet' => $sheet->hash, 'row' => $row->hash, 'col' => 'name0001', 'value' => 'Tanga', 'previous' => 'Moshi'],
        ]])->assertOk()->assertJsonPath('version', 2)->assertJsonPath('applied', 1)->assertJsonPath('rejected.0.reason', 'conflict');
        $this->assertSame('Arusha', $row->fresh()->cells['name0001']);

        $this->api($token, 'GET', route('api.v2.zones.changes', $zone).'?since=1')->assertJsonPath('version', 2)->assertJsonCount(1, 'changes');
    }

    public function test_changing_a_zone_needs_the_ability_and_its_editors(): void
    {
        $zone = Zone::factory()->in($this->workspace)->by($this->owner)->create();
        $sheet = ZoneSheet::factory()->for($zone)->create();
        $op = ['ops' => [['op' => 'renameSheet', 'sheet' => $sheet->hash, 'name' => 'Towns']]];

        $this->api($this->tokenOf($this->owner, [Abilities::ZONES_READ]), 'POST', route('api.v2.zones.changes.store', $zone), $op)->assertForbidden();
        $this->api($this->tokenOf($this->member(), [Abilities::ZONES_WRITE]), 'POST', route('api.v2.zones.changes.store', $zone), $op)->assertForbidden();

        $key = Integration::factory()->in($this->workspace)->can(Abilities::ZONES_WRITE)->create()->issueToken()->plainTextToken;
        $this->api($key, 'POST', route('api.v2.zones.changes.store', $zone), $op)->assertOk()->assertJsonPath('applied', 1);
        $this->assertSame('Towns', $sheet->fresh()->name);
    }
}
