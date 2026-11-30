<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\App\ConnectorsController;
use App\Jobs\CopyToGoogleSheets;
use App\Models\Connector;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\ResponsesDigest;
use App\Support\Connectors\Digests;
use App\Support\Connectors\GoogleSheets;
use App\Support\CurrentWorkspace;
use App\Support\ResponseIntake;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ConnectorsTest
 *
 * Integrations › Connectors (ConnectorsController): email digests (Digests: on their hour, to members, only the forms
 * each may see, nothing when there's nothing new) and Google Sheets copies (GoogleSheets: the install's Google app from
 * Admin › Settings › Connectors, an account connected through Google, a spreadsheet made and filled, then each new
 * response added as a row on its form's tab).
 */
class ConnectorsTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->workspace = Workspace::factory()->create();
        $this->admin = $this->member(WorkspaceRole::Admin);
    }

    /** A workspace member with the given workspace role. */
    private function member(WorkspaceRole $role = WorkspaceRole::Member): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    /** The install's Google app. */
    private function withGoogle(): void
    {
        Settings::put('google.client_id', 'client-123.apps.googleusercontent.com');
        Settings::put('google.client_secret', 'secret-123');
    }

    public function test_only_owners_and_admins_reach_connectors(): void
    {
        $this->actingAs($this->member())->get(route('connectors'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('connectors'))->assertOk()->assertSee(__('No connectors yet'))->assertSee(route('integrations'));
    }

    public function test_an_admin_sets_up_a_digest_for_members_only(): void
    {
        $member = $this->member();
        $outsider = User::factory()->create();

        $this->actingAs($this->admin)->postJson(route('connectors.store'), ['type' => 'digest', 'name' => 'Weekly', 'scope' => 'all', 'frequency' => 'weekly', 'hour' => 7])
            ->assertJsonValidationErrors('recipients');
        $this->postJson(route('connectors.store'), [
            'type' => 'digest', 'name' => 'Weekly', 'scope' => 'all', 'frequency' => 'weekly', 'weekday' => 5, 'hour' => 7, 'recipients' => [$member->hash, $outsider->hash],
        ])->assertOk();

        $connector = Connector::sole();
        $this->assertSame(['frequency' => 'weekly', 'weekday' => 5, 'hour' => 7, 'recipients' => [$member->id]], $connector->settings);
        $this->get(route('connectors'))->assertSee('Weekly')->assertSee($member->name);
    }

    public function test_a_digest_lists_each_persons_new_responses_and_skips_those_with_none(): void
    {
        Notification::fake();
        $owner = $this->member();
        $other = $this->member();
        $mine = Form::factory()->in($this->workspace)->ownedBy($owner)->create(['title' => 'Water access']);
        $theirs = Form::factory()->in($this->workspace)->ownedBy($this->admin)->create(['title' => 'Staff survey']);
        Submission::factory()->to($mine)->count(3)->create(['created_at' => now()->subHours(2)]);
        Submission::factory()->to($mine)->create(['created_at' => now()->subDays(3)]);
        Submission::factory()->to($theirs)->create(['created_at' => now()->subHour()]);
        $connector = Connector::factory()->in($this->workspace)->to($owner, $other, $this->admin)->create();

        Digests::send($connector);

        // each sees only the forms they may open; someone who sees nothing new gets nothing
        Notification::assertSentTo($owner, ResponsesDigest::class, fn (ResponsesDigest $digest) => $digest->total === 3 && $digest->forms[0]['title'] === 'Water access' && count($digest->forms) === 1);
        Notification::assertSentTo($this->admin, ResponsesDigest::class, fn (ResponsesDigest $digest) => $digest->total === 4);
        Notification::assertNotSentTo($other, ResponsesDigest::class);
        $this->assertNotNull($connector->fresh()->last_run_at);
    }

    public function test_digests_go_out_on_their_hour_once(): void
    {
        Notification::fake();
        $this->travelTo(now()->setTimezone(config('app.timezone'))->setTime(8, 5));
        $form = Form::factory()->in($this->workspace)->ownedBy($this->admin)->create();
        Submission::factory()->to($form)->create(['created_at' => now()->subHour()]);
        Connector::factory()->in($this->workspace)->to($this->admin)->create(['settings' => ['frequency' => 'daily', 'hour' => 9, 'recipients' => [$this->admin->id]]]);
        $daily = Connector::factory()->in($this->workspace)->to($this->admin)->create();

        app(CurrentWorkspace::class)->set(null);
        $this->assertSame(1, Digests::sendDue());
        $this->assertSame(0, Digests::sendDue());
        Notification::assertSentToTimes($this->admin, ResponsesDigest::class, 1);
        $this->assertNotNull($daily->fresh()->last_run_at);
    }

    public function test_google_sheets_waits_for_the_install_s_google_app(): void
    {
        $this->actingAs($this->admin)->get(route('connectors'))->assertDontSee('id="addSheets"', false);
        $this->postJson(route('connectors.store'), ['type' => 'sheets', 'name' => 'Sheet', 'scope' => 'all'])->assertUnprocessable();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->postJson(route('admin.settings.google'), ['google_client_id' => 'client-123.apps.googleusercontent.com'])
            ->assertJsonValidationErrors('google_client_secret');
        $this->postJson(route('admin.settings.google'), ['google_client_id' => 'client-123.apps.googleusercontent.com', 'google_client_secret' => 'secret-123'])->assertOk();
        $this->assertTrue(GoogleSheets::configured());
        $this->get(route('admin.settings', ['group' => 'connectors']))->assertSee('client-123.apps.googleusercontent.com')->assertDontSee('secret-123');
    }

    public function test_connecting_google_makes_the_spreadsheet_and_queues_the_responses_already_in(): void
    {
        $this->withGoogle();
        Queue::fake();
        $form = Form::factory()->in($this->workspace)->ownedBy($this->admin)->create();
        Submission::factory()->to($form)->count(2)->create();

        $this->actingAs($this->admin)->postJson(route('connectors.store'), ['type' => 'sheets', 'name' => 'Responses', 'scope' => 'all'])
            ->assertOk()->assertJsonPath('redirect', route('connectors.google', Connector::sole()));
        $connector = Connector::sole();

        $to = $this->get(route('connectors.google', $connector))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(GoogleSheets::AUTH_URL, $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $query);
        $this->assertStringContainsString('drive.file', $query['scope']);

        $claims = rtrim(strtr(base64_encode(json_encode(['email' => 'team@example.org'])), '+/', '-_'), '=');
        Http::fake([
            GoogleSheets::TOKEN_URL => Http::response(['access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_in' => 3600, 'id_token' => "x.$claims.y"]),
            GoogleSheets::SHEETS_URL => Http::response(['spreadsheetId' => 'sheet-9', 'spreadsheetUrl' => 'https://docs.google.com/spreadsheets/d/sheet-9']),
        ]);

        // a stale or forged state is refused
        $this->get(route('connectors.google.callback', ['state' => 'wrong', 'code' => 'abc']))->assertRedirect(route('connectors'));
        $this->get(route('connectors.google', $connector));
        $state = session(ConnectorsController::STATE_SESSION)['state'];
        $this->get(route('connectors.google.callback', ['state' => $state, 'code' => 'abc']))->assertRedirect(route('connectors'));

        $connector->refresh();
        $this->assertSame('refresh-1', $connector->secrets['refresh_token']);
        $this->assertSame(['sheet-9', 'team@example.org'], [$connector->setting('spreadsheet_id'), $connector->setting('account')]);
        Queue::assertPushed(CopyToGoogleSheets::class, fn (CopyToGoogleSheets $job) => count($job->responseIds) === 2);
    }

    public function test_a_new_response_is_added_as_a_row_under_its_questions(): void
    {
        $this->withGoogle();
        $form = Form::factory()->in($this->workspace)->ownedBy($this->admin)->create(['title' => 'Water access', 'content' => ['pages' => [['elements' => [
            ['type' => 'text', 'name' => 'village', 'title' => 'Village'],
            ['type' => 'radiogroup', 'name' => 'source', 'title' => 'Source', 'choices' => [['value' => 'well', 'text' => 'Well']]],
        ]]]]]);
        $connector = Connector::factory()->in($this->workspace)->sheets()->create();
        Http::fake([
            GoogleSheets::TOKEN_URL => Http::response(['access_token' => 'access-1', 'expires_in' => 3600]),
            '*:batchUpdate' => Http::response(['replies' => [['addSheet' => ['properties' => ['sheetId' => 77]]]]]),
            '*:append*' => Http::response([]),
            '*' => Http::response([]),
        ]);

        Queue::fake();
        app(CurrentWorkspace::class)->run($this->workspace, fn () => ResponseIntake::store($form, ['village' => 'Moshi', 'source' => 'well'], [], []));
        $job = Queue::pushedJobs()[CopyToGoogleSheets::class][0]['job'];
        $job->handle();

        Http::assertSent(fn ($request) => str_contains($request->url(), ':append') && $request['values'][0][2] === 'Moshi' && $request['values'][0][3] === 'Well');
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request['values'][0] === [__('Response'), __('Submitted'), 'Village', 'Source']);
        $this->assertNull($connector->fresh()->error);
    }
}
