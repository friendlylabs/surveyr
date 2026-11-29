<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Form;
use App\Models\Submission;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DashboardTest
 *
 * The dashboard (DashboardController): its counts, responses over time and most active forms, over what the user can
 * see; the first steps without forms.
 */
class DashboardTest extends TestCase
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

    /** `count` responses to the form, made `daysAgo` days ago. */
    private function respond(Form $form, int $count = 1, int $daysAgo = 0): void
    {
        Submission::factory()->to($form)->count($count)->create(['created_at' => now()->subDays($daysAgo)]);
    }

    public function test_the_dashboard_renders_for_every_role(): void
    {
        $this->actingAs(User::factory()->role('member')->create())->get(route('dashboard'))
            ->assertOk()->assertSee('<title>Dashboard', false);

        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertOk()->assertSee('<title>Dashboard', false);
    }

    public function test_without_forms_it_shows_the_first_steps(): void
    {
        $this->actingAs($this->member())->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('hasForms', false)
            ->assertSee('Get started')
            ->assertSee('Welcome to')
            ->assertDontSee('Most active forms')
            ->assertDontSee('data-pc-target="#addForm"', false);
    }

    public function test_a_member_sees_only_their_forms_and_a_manager_sees_all(): void
    {
        $member = $this->member();
        $mine = Form::factory()->in($this->workspace)->ownedBy($member)->create(['title' => 'Mine']);
        $theirs = Form::factory()->in($this->workspace)->ownedBy($this->member())->create(['title' => 'Theirs']);
        $this->respond($mine, 2);
        $this->respond($theirs, 3);

        $this->actingAs($member)->get(route('dashboard'))
            ->assertViewHas('counts', fn (array $counts) => $counts['forms'] === 1)
            ->assertViewHas('summary', fn (array $summary) => $summary['total'] === 2)
            ->assertViewHas('activeForms', fn ($rows) => $rows->pluck('form.title')->all() === ['Mine']);

        $this->actingAs($this->member(WorkspaceRole::Admin))->get(route('dashboard'))
            ->assertViewHas('counts', fn (array $counts) => $counts['forms'] === 2)
            ->assertViewHas('summary', fn (array $summary) => $summary['total'] === 5)
            ->assertViewHas('activeForms', fn ($rows) => $rows->pluck('form.title')->all() === ['Theirs', 'Mine']);
    }

    public function test_archived_responses_are_left_out(): void
    {
        $owner = $this->member();
        $form = Form::factory()->in($this->workspace)->ownedBy($owner)->create();
        $this->respond($form, 2);
        $form->submissions()->first()->forceFill(['archived_at' => now()])->save();

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertViewHas('summary', fn (array $summary) => $summary['total'] === 1)
            ->assertViewHas('activeForms', fn ($rows) => $rows[0]['total'] === 1);
    }

    public function test_the_last_30_days_are_set_against_the_30_before(): void
    {
        $owner = $this->member();
        $form = Form::factory()->in($this->workspace)->ownedBy($owner)->create();
        $this->respond($form, 3, 5);
        $this->respond($form, 2, 45);
        $this->respond($form, 1, 200);

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertViewHas('summary', ['total' => 6, 'recent' => 3, 'previous' => 2])
            ->assertViewHas('series', fn (array $series) => count($series) === 365 && array_sum(array_column($series, 'count')) === 6)
            ->assertViewHas('activeForms', fn ($rows) => $rows[0]['total'] === 6 && $rows[0]['recent'] === 3)
            ->assertSee('+50%');
    }

    public function test_the_components_reference_renders(): void
    {
        $this->actingAs(User::factory()->role('member')->create())->get(route('components'))
            ->assertOk()
            ->assertSee('id="demoModal"', false)
            ->assertSee('id="demoOffcanvas"', false);
    }
}
