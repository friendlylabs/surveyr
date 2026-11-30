<?php

namespace Tests\Feature;

use App\Enums\SpaceRole;
use App\Enums\WorkspaceRole;
use App\Models\FlagGroup;
use App\Models\Form;
use App\Models\Space;
use App\Models\Submission;
use App\Models\User;
use App\Models\Workspace;
use App\Support\SubmissionFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/**
 * FlagsTest
 *
 * Flags (FlagGroupsController, FormSettingsController@updateGeneral, FormResponsesController@flag, SubmissionFilters'
 * flag field): flag groups and who manages them, a form picking its group, flagging responses one at a time and in
 * bulk, filtering by flag, and the overview's and exports' flag figures.
 */
class FlagsTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $owner;

    private Form $form;

    private FlagGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->workspace = Workspace::factory()->create();
        $this->owner = $this->member();
        $this->form = Form::factory()->in($this->workspace)->ownedBy($this->owner)->create(['title' => 'Water access', 'content' => ['pages' => [['elements' => [
            ['type' => 'text', 'name' => 'village', 'title' => 'Village'],
        ]]]]]);
        $this->group = FlagGroup::factory()->in($this->workspace)->by($this->owner)->create();
        $this->form->flagGroup()->associate($this->group)->save();
    }

    /** A workspace member with the given workspace role. */
    private function member(WorkspaceRole $role = WorkspaceRole::Member): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    /** A member who sees the form but can't change it (a space Viewer). */
    private function viewer(): User
    {
        $viewer = $this->member();
        $this->form->spaces()->attach(Space::factory()->in($this->workspace)->withMember($viewer, SpaceRole::Viewer)->create());

        return $viewer;
    }

    /** A response, flagged with the given key when one is given. */
    private function respond(string $village, ?string $flag = null): Submission
    {
        $response = Submission::factory()->to($this->form)->create(['data' => ['village' => $village]]);
        if ($flag) {
            $response->forceFill(['flag' => $flag, 'flagged_by' => $this->owner->id, 'flagged_at' => now()])->save();
        }

        return $response;
    }

    /** The responses page with these filters, as the filter panel sends them. */
    private function filtered(array $rules): string
    {
        return route('forms.responses', [$this->form, 'filters' => strtr(base64_encode(json_encode(['rules' => $rules])), '+/', '-_')]);
    }

    public function test_a_flag_group_is_created_with_its_flags_cleaned(): void
    {
        $this->actingAs($this->owner)->postJson(route('flags.store'), [
            'name' => ' Call-backs ',
            'flags' => [
                ['label' => ' Reached ', 'color' => '#19B394'],
                ['label' => '', 'color' => '#000000'],
                ['label' => 'No answer', 'color' => '#e34948', 'key' => 'forged00'],
            ],
        ])->assertOk();

        $group = FlagGroup::where('name', 'Call-backs')->firstOrFail();
        $this->assertSame(['Reached', 'No answer'], array_column($group->flags, 'label'));
        $this->assertSame('#19b394', $group->flags[0]['color']);
        // keys are the app's own: a posted key the group never had is replaced
        $this->assertNotSame('forged00', $group->flags[1]['key']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', $group->flags[1]['key']);
        $this->assertSame($this->owner->id, $group->user_id);
    }

    public function test_a_flag_group_needs_flags_with_unique_labels_and_real_colours(): void
    {
        $this->actingAs($this->owner)->postJson(route('flags.store'), ['name' => 'Empty', 'flags' => [['label' => '', 'color' => '#ffffff']]])
            ->assertJsonValidationErrors(['flags' => 'Add at least one flag.']);
        $this->actingAs($this->owner)->postJson(route('flags.store'), ['name' => 'Twice', 'flags' => [['label' => 'Done', 'color' => '#ffffff'], ['label' => 'done', 'color' => '#000000']]])
            ->assertJsonValidationErrors(['flags.1.label' => '"done" is listed twice.']);
        $this->actingAs($this->owner)->postJson(route('flags.store'), ['name' => 'Colour', 'flags' => [['label' => 'Done', 'color' => 'red']]])
            ->assertJsonValidationErrors(['flags.0.color' => 'Pick a colour for "Done".']);
        $this->actingAs($this->owner)->postJson(route('flags.store'), ['flags' => [['label' => 'Done', 'color' => '#ffffff']]])
            ->assertJsonValidationErrors(['name']);
        $this->assertSame(1, FlagGroup::count());
    }

    public function test_editing_a_group_keeps_its_flags_keys_and_unflags_responses_of_a_flag_taken_out(): void
    {
        $verified = $this->respond('Kongwa', 'a1b2c3d4');
        $rejected = $this->respond('Bahi', 'c3d4e5f6');

        $this->actingAs($this->owner)->postJson(route('flags.update', $this->group), ['name' => 'Review', 'flags' => [
            ['key' => 'a1b2c3d4', 'label' => 'Checked', 'color' => '#2a78d6'],
            ['key' => 'b2c3d4e5', 'label' => 'Needs follow-up', 'color' => '#eda100'],
        ]])->assertOk();

        $this->assertSame(['a1b2c3d4', 'b2c3d4e5'], $this->group->fresh()->keys());
        $this->assertSame('Checked', $this->group->fresh()->flag('a1b2c3d4')['label']);
        $this->assertSame('a1b2c3d4', $verified->fresh()->flag);
        $this->assertNull($rejected->fresh()->flag);
        $this->assertNull($rejected->fresh()->flagged_by);
    }

    public function test_deleting_a_group_leaves_its_forms_without_flags(): void
    {
        $response = $this->respond('Kongwa', 'a1b2c3d4');

        $this->actingAs($this->owner)->postJson(route('flags.destroy', $this->group))->assertOk();

        $this->assertModelMissing($this->group);
        $this->assertNull($this->form->fresh()->flag_group_id);
        $this->assertNull($response->fresh()->flag);
    }

    public function test_only_its_starter_and_workspace_managers_change_a_group(): void
    {
        $other = $this->member();
        $admin = $this->member(WorkspaceRole::Admin);
        $payload = ['name' => 'Taken', 'flags' => [['label' => 'Mine', 'color' => '#000000']]];

        $this->actingAs($other)->get(route('flags'))->assertOk()->assertSee('Field review');
        $this->actingAs($other)->postJson(route('flags.update', $this->group), $payload)->assertForbidden();
        $this->actingAs($other)->postJson(route('flags.destroy', $this->group))->assertForbidden();
        $this->actingAs($admin)->postJson(route('flags.update', $this->group), $payload)->assertOk();
    }

    public function test_another_workspace_cant_reach_a_group(): void
    {
        $outsider = User::factory()->create();
        $elsewhere = Workspace::factory()->create();
        $elsewhere->addMember($outsider, WorkspaceRole::Owner);
        $outsider->switchWorkspace($elsewhere);

        $this->actingAs($outsider)->postJson(route('flags.destroy', $this->group))->assertNotFound();
        $this->actingAs($outsider)->get(route('flags'))->assertDontSee($this->group->hash);
    }

    public function test_switching_a_forms_group_clears_its_responses_flags(): void
    {
        $response = $this->respond('Kongwa', 'a1b2c3d4');
        $other = FlagGroup::factory()->in($this->workspace)->create(['name' => 'Other']);

        // saving the same group keeps the flags
        $this->actingAs($this->owner)->postJson(route('forms.settings.general', $this->form), ['title' => 'Water access', 'flag_group' => $this->group->hash])->assertOk();
        $this->assertSame('a1b2c3d4', $response->fresh()->flag);

        $this->actingAs($this->owner)->postJson(route('forms.settings.general', $this->form), ['title' => 'Water access', 'flag_group' => $other->hash])->assertOk();
        $this->assertSame($other->id, $this->form->fresh()->flag_group_id);
        $this->assertNull($response->fresh()->flag);

        $this->actingAs($this->owner)->postJson(route('forms.settings.general', $this->form), ['title' => 'Water access', 'flag_group' => 'nosuchgroup0000000000'])
            ->assertJsonValidationErrors(['flag_group']);
        $this->actingAs($this->owner)->postJson(route('forms.settings.general', $this->form), ['title' => 'Water access', 'flag_group' => ''])->assertOk();
        $this->assertNull($this->form->fresh()->flag_group_id);
        $this->actingAs($this->viewer())->postJson(route('forms.settings.general', $this->form), ['title' => 'Water access', 'flag_group' => $other->hash])->assertForbidden();

        // a save without the field leaves the group alone
        $this->form->flagGroup()->associate($other)->save();
        $this->actingAs($this->owner)->postJson(route('forms.settings.general', $this->form), ['title' => 'Water access'])->assertOk();
        $this->assertSame($other->id, $this->form->fresh()->flag_group_id);
    }

    public function test_a_response_is_flagged_in_place_noting_who_and_when(): void
    {
        $response = $this->respond('Kongwa');

        $this->actingAs($this->owner)->postJson(route('forms.responses.flag', $this->form), ['responses' => [$response->hash], 'flag' => 'a1b2c3d4', 'inline' => 1])
            ->assertOk()
            ->assertJsonMissingPath('redirect')
            ->assertJsonPath('flag.flag', 'a1b2c3d4')
            ->assertJsonPath('flag.flaggedBy', $this->owner->name);
        $this->assertStringContainsString('Verified', $this->actingAs($this->owner)->postJson(route('forms.responses.flag', $this->form), ['responses' => [$response->hash], 'flag' => 'a1b2c3d4', 'inline' => 1])->json('flag.flagBadge'));

        $response->refresh();
        $this->assertSame([$this->owner->id, true], [$response->flagged_by, $response->flagged_at !== null]);

        $this->actingAs($this->owner)->postJson(route('forms.responses.flag', $this->form), ['responses' => [$response->hash], 'flag' => '', 'inline' => 1])->assertOk();
        $this->assertNull($response->fresh()->flag);
        $this->assertNull($response->fresh()->flagged_at);
    }

    public function test_responses_are_flagged_in_bulk(): void
    {
        $first = $this->respond('Kongwa');
        $second = $this->respond('Bahi');

        $this->actingAs($this->owner)->postJson(route('forms.responses.flag', $this->form), ['responses' => [$first->hash, $second->hash], 'flag' => 'c3d4e5f6'])
            ->assertOk()
            ->assertJson(['message' => '2 responses flagged Rejected']);
        $this->assertSame(['c3d4e5f6', 'c3d4e5f6'], [$first->fresh()->flag, $second->fresh()->flag]);
    }

    public function test_only_the_forms_own_flags_by_its_editors(): void
    {
        $response = $this->respond('Kongwa');

        $this->actingAs($this->owner)->postJson(route('forms.responses.flag', $this->form), ['responses' => [$response->hash], 'flag' => 'deadbeef'])
            ->assertJsonValidationErrors(['flag' => 'That flag isn\'t one of this form\'s.']);
        $this->actingAs($this->viewer())->postJson(route('forms.responses.flag', $this->form), ['responses' => [$response->hash], 'flag' => 'a1b2c3d4'])->assertForbidden();

        $this->form->flagGroup()->dissociate()->save();
        $this->actingAs($this->owner)->postJson(route('forms.responses.flag', $this->form), ['responses' => [$response->hash], 'flag' => 'a1b2c3d4'])
            ->assertJsonValidationErrors(['flag' => 'This form has no flag group.']);
        $this->assertNull($response->fresh()->flag);
    }

    public function test_the_table_shows_each_responses_flag_with_a_menu_for_editors_only(): void
    {
        $this->respond('Kongwa', 'a1b2c3d4');
        $this->respond('Bahi');

        $this->actingAs($this->owner)->get(route('forms.responses', $this->form))
            ->assertOk()
            ->assertSee('Verified')
            ->assertSee('Unflagged')
            ->assertSee('data-flag-menu', false)
            ->assertSee('Flag as Rejected');
        $this->actingAs($this->viewer())->get(route('forms.responses', $this->form))
            ->assertOk()
            ->assertSee('Verified')
            ->assertDontSee('data-flag-menu', false);
    }

    public function test_responses_filter_by_flag_and_by_unflagged(): void
    {
        $this->respond('Kongwa', 'a1b2c3d4');
        $this->respond('Bahi', 'c3d4e5f6');
        $this->respond('Dodoma');

        $this->actingAs($this->owner)->get($this->filtered([['question' => SubmissionFilters::FLAG, 'operator' => 'in', 'value' => ['a1b2c3d4']]]))
            ->assertSee('Kongwa')->assertDontSee('Bahi')->assertDontSee('Dodoma');
        $this->actingAs($this->owner)->get($this->filtered([['question' => SubmissionFilters::FLAG, 'operator' => 'in', 'value' => ['a1b2c3d4', SubmissionFilters::UNFLAGGED]]]))
            ->assertSee('Kongwa')->assertDontSee('Bahi')->assertSee('Dodoma');
        $this->actingAs($this->owner)->get($this->filtered([['question' => SubmissionFilters::FLAG, 'operator' => 'notIn', 'value' => ['a1b2c3d4']]]))
            ->assertDontSee('Kongwa')->assertSee('Bahi')->assertSee('Dodoma');
        $this->actingAs($this->owner)->get($this->filtered([['question' => SubmissionFilters::FLAG, 'operator' => 'empty']]))
            ->assertDontSee('Kongwa')->assertSee('Dodoma');
    }

    public function test_the_flag_filter_is_only_offered_with_a_flag_group(): void
    {
        $this->assertArrayHasKey(SubmissionFilters::FLAG, SubmissionFilters::fieldsFor($this->form));
        $this->assertSame('Unflagged', SubmissionFilters::fieldsFor($this->form)[SubmissionFilters::FLAG]['choices'][SubmissionFilters::UNFLAGGED]);

        $this->form->flagGroup()->dissociate()->save();
        $this->assertArrayNotHasKey(SubmissionFilters::FLAG, SubmissionFilters::fieldsFor($this->form->fresh()));
    }

    public function test_the_overview_counts_responses_awaiting_a_flag(): void
    {
        $this->travel(-3)->days();
        $this->respond('Old one');
        $this->travelBack();
        $this->respond('Kongwa', 'a1b2c3d4');
        $this->respond('Bahi');

        $page = $this->actingAs($this->owner)->get(route('forms.show', $this->form))->assertOk();
        $page->assertSee('Awaiting flag')->assertSee('Oldest 3d')->assertSee('Responses by flag');
        $this->assertSame(2, $page->viewData('flagStats')['unflagged']);
        $this->assertSame(1, collect($page->viewData('flagStats')['items'])->firstWhere('key', 'a1b2c3d4')['count']);
    }

    public function test_the_export_carries_each_responses_flag(): void
    {
        $this->respond('Kongwa', 'a1b2c3d4');

        $download = $this->actingAs($this->owner)->post(route('forms.responses.export', $this->form), ['details' => 1])->assertOk();
        $path = $download->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);

        foreach (['Flag', 'Flagged by', 'Flagged at', 'Verified', $this->owner->name] as $text) {
            $this->assertStringContainsString(e($text), $xml);
        }
    }
}
