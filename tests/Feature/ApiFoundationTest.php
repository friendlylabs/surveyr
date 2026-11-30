<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\ApiRequest;
use App\Models\Form;
use App\Models\Integration;
use App\Models\User;
use App\Models\Workspace;
use App\Providers\AppServiceProvider;
use App\Support\Api\Abilities;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ApiFoundationTest
 *
 * The API's foundation (/api/v2): tokens only (personal tokens and integration keys, Sanctum), the workspace each
 * works in, disabled and expired tokens refused, the per-token rate limit, the request log and the docs at /docs/api (and as llms.txt).
 */
class ApiFoundationTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->workspace = Workspace::factory()->create(['name' => 'Field team']);
    }

    /** A workspace member with the given workspace role. */
    private function member(WorkspaceRole $role = WorkspaceRole::Member): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    /** GET /api/v2/me with the plain token, as a fresh request (the test app keeps a guard's user otherwise). */
    private function me(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson(route('api.v2.me'));
    }

    public function test_the_api_needs_a_token_and_ignores_the_app_session(): void
    {
        $this->getJson(route('api.v2.me'))->assertUnauthorized();
        $this->actingAs($this->member())->getJson(route('api.v2.me'))->assertUnauthorized();
        $this->withToken('surveyr_not-a-real-token')->getJson(route('api.v2.me'))->assertUnauthorized();
    }

    public function test_a_personal_token_acts_as_its_person_in_their_workspace(): void
    {
        $user = $this->member();
        $token = $user->createToken('Laptop', [Abilities::FORMS_READ])->plainTextToken;

        // "surveyr_…", no id: the prefix lets secret scanners spot a leaked token
        $this->assertStringStartsWith('surveyr_', $token);
        $this->me($token)->assertOk()->assertExactJson(['data' => [
            'type' => 'user',
            'id' => $user->hash,
            'name' => $user->name,
            'email' => $user->email,
            'workspace' => ['id' => $this->workspace->hash, 'name' => 'Field team'],
            'token' => ['name' => 'Laptop', 'abilities' => [Abilities::FORMS_READ], 'expires_at' => null],
        ]]);
    }

    public function test_a_disabled_persons_and_an_expired_token_stop_working(): void
    {
        $user = $this->member();
        $token = $user->createToken('Phone')->plainTextToken;
        $user->forceFill(['disabled_at' => now()])->save();
        $this->me($token)->assertForbidden();

        $expired = $this->member()->createToken('Old', ['*'], now()->subMinute())->plainTextToken;
        $this->me($expired)->assertUnauthorized();
    }

    public function test_an_integration_key_works_in_its_workspace_with_its_forms(): void
    {
        $kept = Form::factory()->in($this->workspace)->create();
        Form::factory()->in($this->workspace)->create();
        Form::factory()->create();
        $integration = Integration::factory()->in($this->workspace)->create(['all_forms' => false]);
        $integration->forms()->attach($kept);

        $this->me($integration->issueToken()->plainTextToken)->assertOk()
            ->assertJsonPath('data.type', 'integration')
            ->assertJsonPath('data.id', $integration->hash)
            ->assertJsonPath('data.forms', [$kept->hash])
            ->assertJsonPath('data.workspace.id', $this->workspace->hash)
            ->assertJsonPath('data.token.abilities', [Abilities::FORMS_READ, Abilities::RESPONSES_READ])
            ->assertJsonMissingPath('data.email');

        // only the chosen form, and never another workspace's
        app(CurrentWorkspace::class)->run($this->workspace, fn () => $this->assertSame([$kept->id], $integration->reachableForms()->pluck('id')->all()));
        $integration->update(['all_forms' => true]);
        app(CurrentWorkspace::class)->run($this->workspace, fn () => $this->assertCount(2, $integration->reachableForms()->get()));
    }

    public function test_rotating_a_key_ends_the_old_one(): void
    {
        $integration = Integration::factory()->in($this->workspace)->can(Abilities::ZONES_READ, 'nonsense')->create();
        $old = $integration->issueToken()->plainTextToken;
        $new = $integration->issueToken()->plainTextToken;

        $this->me($old)->assertUnauthorized();
        $this->me($new)->assertOk()->assertJsonPath('data.token.abilities', [Abilities::ZONES_READ]);
        $this->assertSame(1, $integration->tokens()->count());
    }

    public function test_calls_are_noted_and_limited_per_token(): void
    {
        $user = $this->member();
        $token = $user->createToken('Laptop');

        $this->me($token->plainTextToken)->assertOk()->assertHeader('X-RateLimit-Limit', (string) AppServiceProvider::API_PER_MINUTE);

        $logged = ApiRequest::sole();
        $this->assertSame([$this->workspace->id, $user->id, $token->accessToken->id, 'GET', '/api/v2/me', 200],
            [$logged->workspace_id, $logged->tokenable_id, $logged->token_id, $logged->method, $logged->path, $logged->status]);

        // refused calls without a token aren't kept; old ones are pruned
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->getJson(route('api.v2.me'))->assertUnauthorized();
        $this->assertSame(1, ApiRequest::count());
        $logged->forceFill(['created_at' => now()->subDays(ApiRequest::KEEP_DAYS + 1)])->save();
        $this->artisan('model:prune', ['--model' => [ApiRequest::class]])->assertSuccessful();
        $this->assertSame(0, ApiRequest::count());
    }

    public function test_only_the_workspaces_managers_manage_integration_keys(): void
    {
        $integration = Integration::factory()->in($this->workspace)->create();

        app(CurrentWorkspace::class)->run($this->workspace, function () use ($integration) {
            $this->assertTrue($this->member(WorkspaceRole::Admin)->can('update', $integration));
            $this->assertTrue($this->member(WorkspaceRole::Owner)->can('create', Integration::class));
            $this->assertFalse($this->member()->can('viewAny', Integration::class));
            $this->assertFalse($this->member()->can('delete', $integration));
        });
    }

    public function test_the_docs_are_for_signed_in_people_and_cover_v2(): void
    {
        $this->get(route('scramble.docs.ui'))->assertRedirect(route('auth.login'));

        $this->actingAs($this->member());
        $this->get(route('scramble.docs.ui'))->assertOk();
        $this->getJson(route('scramble.docs.document'))->assertOk()
            ->assertJsonPath('info.title', 'Surveyr API')
            ->assertJsonPath('components.securitySchemes.http.scheme', 'bearer')
            ->assertJsonStructure(['paths' => ['/me']]);

        // the same docs as Markdown for language models, sections in the docs' order
        $text = $this->get(route('docs.api.llms'))->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8')->getContent();
        $this->assertStringStartsWith('# ', $text);
        $this->assertStringContainsString('`POST /auth/password` (no key needed)', $text);
        $this->assertTrue(strpos($text, '## Auth') < strpos($text, '## Forms') && strpos($text, '## Forms') < strpos($text, '## Zones'));
    }
}
