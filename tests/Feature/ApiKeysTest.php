<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Form;
use App\Models\Integration;
use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Api\Abilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ApiKeysTest
 *
 * Managing API access: the workspace's integration keys (IntegrationsController: Owner and Admins only; made, edited,
 * rotated and revoked, each shown once).
 */
class ApiKeysTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->workspace = Workspace::factory()->create();
    }

    /** A workspace member with the given workspace role. */
    private function member(WorkspaceRole $role = WorkspaceRole::Member): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    public function test_only_owners_and_admins_reach_integrations(): void
    {
        $this->actingAs($this->member())->get(route('integrations'))->assertForbidden();
        $this->actingAs($this->member())->get(route('dashboard'))->assertDontSee(route('integrations'));

        $this->actingAs($this->member(WorkspaceRole::Admin))->get(route('integrations'))->assertOk()->assertSee(__('No API keys yet'));
        $this->get(route('dashboard'))->assertSee(route('integrations'));
    }

    public function test_an_admin_makes_a_key_for_chosen_forms_and_sees_it_once(): void
    {
        $admin = $this->member(WorkspaceRole::Admin);
        $form = Form::factory()->in($this->workspace)->create();
        Form::factory()->in($this->workspace)->create();

        $plain = $this->actingAs($admin)->postJson(route('integrations.store'), [
            'name' => 'Warehouse', 'abilities' => [Abilities::FORMS_READ, Abilities::RESPONSES_READ],
            'scope' => 'chosen', 'forms' => [$form->hash, 'not-a-form'], 'expires' => 'never',
        ])->assertOk()->json('key');

        $integration = Integration::sole();
        $this->assertSame($admin->id, $integration->user_id);
        $this->assertFalse($integration->all_forms);
        $this->assertSame([$form->id], $integration->forms()->pluck('forms.id')->all());
        $this->assertNull($integration->tokens()->sole()->expires_at);

        // the key works for its form only
        $this->app['auth']->forgetGuards();
        $this->withToken($plain)->getJson(route('api.v2.forms.index'))->assertOk()->assertJsonCount(1, 'data');

        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($admin)->get(route('integrations'))->assertSee('Warehouse')->assertDontSee($plain);
        $this->postJson(route('integrations.store'), ['name' => 'x', 'abilities' => [Abilities::FORMS_READ], 'scope' => 'chosen', 'expires' => '30'])
            ->assertJsonValidationErrors(['forms']);
    }

    public function test_editing_a_key_changes_what_it_may_do_at_once(): void
    {
        $integration = Integration::factory()->in($this->workspace)->can(Abilities::FORMS_READ)->create();
        $integration->issueToken();

        $this->actingAs($this->member(WorkspaceRole::Admin))->postJson(route('integrations.update', $integration), [
            'name' => 'Renamed', 'abilities' => [Abilities::ZONES_READ], 'scope' => 'all',
        ])->assertOk();

        $this->assertSame('Renamed', $integration->fresh()->name);
        $this->assertSame([Abilities::ZONES_READ], $integration->tokens()->sole()->abilities);
    }

    public function test_rotating_keeps_the_lifetime_and_revoking_ends_the_key(): void
    {
        $admin = $this->member(WorkspaceRole::Admin);
        $integration = Integration::factory()->in($this->workspace)->create();
        $issued = $integration->issueToken(now()->addDays(30));

        $this->travel(5)->days();
        $plain = $this->actingAs($admin)->postJson(route('integrations.rotate', $integration))->assertOk()->json('key');
        // the same token, with a new secret
        $token = $integration->tokens()->sole();
        $this->assertSame($issued->accessToken->hash, $token->hash);
        $this->assertStringStartsWith('surveyr_', $plain);
        $this->assertTrue($token->expires_at->between(now()->addDays(29), now()->addDays(31)));

        $this->app['auth']->forgetGuards();
        $this->withToken($issued->plainTextToken)->getJson(route('api.v2.me'))->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($plain)->getJson(route('api.v2.me'))->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($admin);

        $this->postJson(route('integrations.destroy', $integration))->assertOk();
        $this->assertModelMissing($integration);
        $this->assertSame(0, PersonalAccessToken::count());

        // members can't touch keys
        $other = Integration::factory()->in($this->workspace)->create();
        $this->actingAs($this->member())->postJson(route('integrations.destroy', $other))->assertForbidden();
    }
}
