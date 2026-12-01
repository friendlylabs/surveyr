<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\AuditLog;
use App\Models\Form;
use App\Models\Integration;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Api\Abilities;
use App\Support\Audit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AuditLogTest
 *
 * The audit trail (Audit, AuditLog): sign-ins and account security, admin changes and data changes are recorded with
 * who did them (a person or an API key) and from where, secrets never kept; a workspace's Owner and Admins see its
 * entries, install admins see everything; entries are pruned after the retention chosen in Admin › Settings.
 */
class AuditLogTest extends TestCase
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
    private function member(WorkspaceRole $role = WorkspaceRole::Member, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    public function test_sign_ins_and_failed_tries_are_recorded_under_the_install(): void
    {
        $user = $this->member(attributes: ['email' => 'jane@example.com', 'password' => 'secret-password']);

        $this->postJson(route('auth.authenticate'), ['email' => 'jane@example.com', 'password' => 'wrong']);
        $this->postJson(route('auth.authenticate'), ['email' => 'jane@example.com', 'password' => 'secret-password']);

        $failed = AuditLog::where('event', 'auth.sign_in_failed')->sole();
        $this->assertSame([$user->id, null, 'jane@example.com'], [$failed->actor_id, $failed->workspace_id, $failed->properties['email']]);
        $signedIn = AuditLog::where('event', 'auth.signed_in')->sole();
        $this->assertSame(['user', 'web', '127.0.0.1'], [$signedIn->actor_type, $signedIn->via, $signedIn->ip_address]);
    }

    public function test_changes_are_recorded_with_who_made_them_and_secrets_left_out(): void
    {
        $owner = $this->member();
        $form = Form::factory()->in($this->workspace)->ownedBy($owner)->create(['title' => 'Water access']);

        $this->actingAs($owner)->postJson(route('forms.settings.access', $form), ['access_code' => 'open-sesame'])->assertOk();
        $this->postJson(route('forms.archive', $form))->assertOk();

        $access = AuditLog::where('event', 'form.settings_changed')->sole();
        $this->assertSame([$this->workspace->id, 'Water access', $owner->name], [$access->workspace_id, $access->subject_label, $access->actor_name]);
        $this->assertSame('••••', $access->properties['access_code']);
        $this->assertDatabaseMissing('audit_logs', ['properties' => json_encode(['access_code' => 'open-sesame'])]);
        $this->assertTrue(AuditLog::where('event', 'form.archived')->exists());
    }

    public function test_an_api_key_s_changes_name_the_key(): void
    {
        $form = Form::factory()->in($this->workspace)->create();
        $key = Integration::factory()->in($this->workspace)->can(Abilities::FORMS_WRITE)->create(['name' => 'Warehouse'])->issueToken()->plainTextToken;

        $this->withToken($key)->postJson(route('api.v2.forms.archive', $form))->assertOk();

        $entry = AuditLog::where('event', 'form.archived')->sole();
        $this->assertSame(['integration', 'Warehouse', 'api'], [$entry->actor_type, $entry->actor_name, $entry->via]);
    }

    public function test_design_autosaves_are_recorded_once_in_a_while(): void
    {
        $owner = $this->member();
        $form = Form::factory()->in($this->workspace)->ownedBy($owner)->create();
        $this->actingAs($owner);

        foreach ([0, 1, 2] as $revision) {
            $this->postJson(route('forms.build.save', $form), ['content' => ['title' => 'T', 'pages' => []], 'revision' => $revision])->assertOk();
        }
        $this->assertSame(1, AuditLog::where('event', 'form.design_changed')->count());

        $this->travel(Audit::COALESCE_MINUTES + 1)->minutes();
        $this->postJson(route('forms.build.save', $form), ['content' => ['title' => 'T', 'pages' => []], 'revision' => 3])->assertOk();
        $this->assertSame(2, AuditLog::where('event', 'form.design_changed')->count());
    }

    public function test_owners_see_their_workspace_and_admins_see_everything(): void
    {
        $other = Workspace::factory()->create();
        Audit::record('form.created', properties: ['note' => 'ours'], workspace: $this->workspace);
        Audit::record('form.created', properties: ['note' => 'theirs'], workspace: $other);
        Audit::record('settings.updated', properties: ['group' => 'notifications'], workspace: false);

        $this->actingAs($this->member())->get(route('audit'))->assertForbidden();
        $this->actingAs($this->member(WorkspaceRole::Admin))->get(route('audit'))->assertOk()
            ->assertSee('ours')->assertDontSee('theirs')->assertDontSee(__('Changed settings'));

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.audit'))->assertOk()->assertSee('ours')->assertSee('theirs')->assertSee(__('Changed settings'));
        $this->get(route('admin.audit', ['category' => 'admin']))->assertSee(__('Changed settings'))->assertDontSee('ours');
        $this->actingAs($this->member(WorkspaceRole::Admin))->get(route('admin.audit'))->assertForbidden();
    }

    public function test_the_hourly_prune_names_real_models_including_the_audit_log(): void
    {
        $prune = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'model:prune'));

        preg_match_all('/--model="([^"]+)"/', (string) $prune?->command, $models);
        $this->assertContains(AuditLog::class, $models[1]);
        foreach ($models[1] as $model) {
            $this->assertTrue(class_exists($model), "{$model} doesn't exist");
        }
    }

    public function test_entries_are_kept_for_the_chosen_time(): void
    {
        $admin = User::factory()->admin()->create();
        $old = Audit::record('form.created', workspace: false);
        $old->forceFill(['created_at' => now()->subDays(100)])->save();

        $this->actingAs($admin)->postJson(route('admin.settings.general'), ['audit_keep' => '90'])->assertOk();
        $this->artisan('model:prune', ['--model' => [AuditLog::class]]);
        $this->assertModelMissing($old);

        $this->postJson(route('admin.settings.general'), ['audit_keep' => 'forever'])->assertOk();
        $this->assertNull(AuditLog::keepDays());
        $this->assertTrue(AuditLog::where('event', 'settings.updated')->exists());
    }
}
