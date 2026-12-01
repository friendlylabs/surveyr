<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\Report;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\ReportPolicy;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

/**
 * ReportsTest
 *
 * Reports (ReportsController, ReportPolicy, ReportShareController, Public\ReportsController): who lists, reads, edits
 * and deletes one, starting one over forms, what readers see (the published document, never the draft), and the
 * public link with the answers saved at publishing.
 */
class ReportsTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReports();
    }

    public function test_the_list_shows_only_reports_whose_forms_the_user_can_see(): void
    {
        $mine = $this->report();
        $hidden = $this->report([], $this->surveyForm('Clinic survey'));
        $viewer = $this->viewer();

        $this->actingAs($viewer)->get(route('reports'))
            ->assertOk()
            ->assertSee($mine->title)
            ->assertDontSee($hidden->title);
    }

    public function test_a_member_starts_a_report_over_forms_they_can_see(): void
    {
        $second = $this->surveyForm('Water survey');

        $this->actingAs($this->owner)->postJson(route('reports.store'), [
            'title' => 'First round',
            'forms' => [$this->form->hash, $second->hash],
        ])->assertOk()->assertJson(['success' => true]);

        $report = Report::firstOrFail();
        $this->assertSame('First round', $report->title);
        $this->assertSame($this->owner->id, $report->user_id);
        // named after their titles for SurveyQL, kept apart
        $this->assertSame(['water_survey', 'water_survey_2'], $report->forms->pluck('pivot.alias')->all());
    }

    public function test_a_report_cant_be_started_over_a_form_the_user_cant_see(): void
    {
        $other = $this->member();

        $this->actingAs($other)->postJson(route('reports.store'), ['title' => 'Peek', 'forms' => [$this->form->hash]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['forms' => 'Pick forms you can see.']);
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_starting_a_report_needs_a_title_and_a_form(): void
    {
        $this->actingAs($this->owner)->postJson(route('reports.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'forms']);
    }

    public function test_readers_see_the_published_document_not_the_draft(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->create([
            'content' => ['sections' => [['title' => 'What we found', 'body' => 'Most use boreholes.']]],
            'draft' => ['sections' => [['title' => 'Still writing', 'body' => '']]],
            'published_at' => now(),
        ]);

        $this->actingAs($this->viewer())->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('What we found')
            ->assertSee('Most use boreholes.')
            ->assertDontSee('Still writing')
            ->assertDontSee(route('reports.edit', $report));
    }

    public function test_an_unpublished_report_says_so(): void
    {
        $report = $this->report([['title' => 'Draft only', 'body' => '']]);

        $this->actingAs($this->owner)->get(route('reports.show', $report))
            ->assertOk()
            ->assertSee('Not yet published')
            ->assertDontSee('Draft only');
    }

    public function test_a_published_report_with_only_blank_sections_says_its_empty(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)
            ->sections([['id' => 'aa000001', 'title' => '', 'body' => '  ', 'charts' => []], ['id' => 'aa000002', 'title' => 'Kept', 'body' => '', 'charts' => []]])
            ->published()->create();

        // a blank section is left out; one with a title shows
        $this->actingAs($this->owner)->get(route('reports.show', $report))
            ->assertSee('Kept')
            ->assertDontSee('section-aa000001', false)
            ->assertDontSee('Nothing in this report yet');

        $report->forceFill(['content' => ['sections' => [['id' => 'aa000001', 'title' => '', 'body' => '', 'charts' => []]]]])->save();
        $this->actingAs($this->owner)->get(route('reports.show', $report))
            ->assertSee('Nothing in this report yet')
            ->assertSee('Give its sections some text or charts in the editor, then publish it.');
    }

    public function test_a_report_is_hidden_from_someone_who_cant_see_its_forms(): void
    {
        $report = $this->report();

        $this->actingAs($this->member())->get(route('reports.show', $report))->assertForbidden();
    }

    public function test_another_workspace_cant_reach_a_report(): void
    {
        $report = $this->report();
        $outsider = User::factory()->create();
        $elsewhere = Workspace::factory()->create();
        $elsewhere->addMember($outsider, WorkspaceRole::Owner);
        $outsider->switchWorkspace($elsewhere);

        $this->actingAs($outsider)->get(route('reports.show', $report))->assertNotFound();
    }

    public function test_the_policy_matrix(): void
    {
        $report = $this->report();
        $policy = new ReportPolicy;
        $viewer = $this->viewer();
        $stranger = $this->member();
        $admin = $this->member(WorkspaceRole::Admin);
        $empty = Report::factory()->by($this->owner)->in($this->workspace)->create();
        // workspace roles are read from the current workspace, as a request sets it
        app(CurrentWorkspace::class)->set($this->workspace);

        // the starter
        $this->assertTrue($policy->view($this->owner, $report));
        $this->assertTrue($policy->update($this->owner, $report));
        $this->assertTrue($policy->delete($this->owner, $report));
        // sees the forms but can't edit them, and didn't start it
        $this->assertTrue($policy->view($viewer, $report));
        $this->assertFalse($policy->update($viewer, $report));
        $this->assertFalse($policy->delete($viewer, $report));
        // can't see the forms
        $this->assertFalse($policy->view($stranger, $report));
        $this->assertFalse($policy->update($stranger, $report));
        // a workspace admin does everything
        $this->assertTrue($policy->update($admin, $report));
        $this->assertTrue($policy->delete($admin, $report));
        // a report with no forms is its starter's alone
        $this->assertTrue($policy->view($this->owner, $empty));
        $this->assertFalse($policy->view($viewer, $empty));
    }

    public function test_someone_who_can_edit_every_form_edits_the_report(): void
    {
        $report = $this->report();
        $collaborator = $this->member();
        $this->form->collaborators()->attach($collaborator);

        $this->assertTrue((new ReportPolicy)->update($collaborator, $report->fresh()));
        $this->assertFalse((new ReportPolicy)->delete($collaborator, $report->fresh()));
    }

    public function test_renaming_and_deleting_a_report(): void
    {
        $report = $this->report();

        $this->actingAs($this->owner)->postJson(route('reports.update', $report), ['title' => 'Renamed', 'description' => 'A line'])->assertOk();
        $this->assertSame(['Renamed', 'A line'], [$report->fresh()->title, $report->fresh()->description]);

        $this->actingAs($this->owner)->postJson(route('reports.destroy', $report))->assertOk();
        $this->assertModelMissing($report);
        $this->assertModelExists($this->form);
    }

    public function test_a_reader_who_cant_edit_cant_rename_or_delete(): void
    {
        $report = $this->report();
        $viewer = $this->viewer();

        $this->actingAs($viewer)->postJson(route('reports.update', $report), ['title' => 'Mine now'])->assertForbidden();
        $this->actingAs($viewer)->postJson(route('reports.destroy', $report))->assertForbidden();
        $this->assertModelExists($report);
    }

    public function test_the_public_link_is_turned_on_and_off(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->published()->create();

        $this->actingAs($this->owner)->postJson(route('reports.share', $report), ['return' => 'edit'])
            ->assertOk()
            ->assertJsonPath('redirect', route('reports.edit', $report));
        $key = $report->fresh()->share_key;
        $this->assertMatchesRegularExpression('/^[a-f0-9]{20}$/', $key);
        $this->get(route('public.reports.show', $key))->assertOk();

        $this->actingAs($this->owner)->postJson(route('reports.share.destroy', $report))
            ->assertOk()
            ->assertJsonPath('redirect', route('reports.show', $report));
        $this->assertNull($report->fresh()->share_key);
        $this->get(route('public.reports.show', $key))->assertNotFound();
    }

    public function test_an_unpublished_report_cant_be_shared(): void
    {
        $report = $this->report();

        $this->actingAs($this->owner)->postJson(route('reports.share', $report))->assertStatus(422);
        $this->assertNull($report->fresh()->share_key);
    }

    public function test_only_its_editors_share_a_report(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->published()->create();

        $this->actingAs($this->viewer())->postJson(route('reports.share', $report))->assertForbidden();
    }

    public function test_the_public_link_shows_charts_and_saved_answers_but_no_responses(): void
    {
        $this->respond(['source' => 'bh', 'notes' => 'Private note about the Banda family']);
        $this->respond(['source' => 'rv']);
        $report = Report::factory()->by($this->owner)->on($this->form)->create([
            'content' => ['sections' => [
                ['title' => 'Summary', 'body' => 'We heard from query:{water_survey | count} households.'],
                $this->chartsSection(),
            ]],
            'answers' => ['water_survey | count' => '2'],
            'published_at' => now(),
            'share_key' => 'abcdef0123456789abcd',
        ]);

        $page = $this->get(route('public.reports.show', 'abcdef0123456789abcd'))->assertOk();

        $page->assertSee('<span class="pc-report-query" data-report-query="water_survey | count">2</span>', false)
            ->assertSee('Water source')
            ->assertSee('Borehole')
            ->assertDontSee('Banda family')
            // no data url: the queries were answered at publishing
            ->assertDontSee(route('reports.data', $report));
        $this->assertNull(json_decode($this->configOf($page->getContent()), true)['dataUrl']);
    }

    public function test_the_public_link_lists_its_sections(): void
    {
        Report::factory()->by($this->owner)->on($this->form)->sections([
            ['title' => 'Summary', 'body' => 'Some text.'],
            ['title' => '', 'body' => 'An untitled section.'],
        ])->published()->create(['share_key' => 'abcdef0123456789abcd']);

        $this->get(route('public.reports.show', 'abcdef0123456789abcd'))
            ->assertOk()
            ->assertSee('data-report-contents', false)
            ->assertSeeInOrder(['Summary', 'Section 2']);
    }

    public function test_a_public_link_with_one_section_has_no_contents(): void
    {
        Report::factory()->by($this->owner)->on($this->form)->sections([['title' => 'Summary', 'body' => 'Some text.']])
            ->published()->create(['share_key' => 'abcdef0123456789abcd']);

        $this->get(route('public.reports.show', 'abcdef0123456789abcd'))
            ->assertOk()
            ->assertDontSee('data-report-contents', false);
    }

    public function test_the_public_link_counts_in_the_reports_workspace_whoever_is_signed_in(): void
    {
        $this->respond(['source' => 'bh']);
        $report = Report::factory()->by($this->owner)->on($this->form)->sections([$this->chartsSection()])->published()->create(['share_key' => 'abcdef0123456789abcd']);
        $outsider = User::factory()->create();
        $elsewhere = Workspace::factory()->create();
        $elsewhere->addMember($outsider, WorkspaceRole::Owner);
        $outsider->switchWorkspace($elsewhere);

        $config = json_decode($this->configOf($this->actingAs($outsider)->get(route('public.reports.show', 'abcdef0123456789abcd'))->assertOk()->getContent()), true);

        $this->assertSame(1, $config['summaries'][0]['answered']);
        $this->assertSame($report->hash, Report::withoutGlobalScopes()->first()->hash);
    }

    public function test_report_text_is_escaped(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->create([
            'title' => '<b>Bold</b> title',
            'content' => ['sections' => [['title' => '<script>alert(1)</script>', 'body' => "<img src=x onerror=alert(1)>\nquery:{<i>x</i>}"]]],
            'answers' => ['<i>x</i>' => '<script>bad()</script>'],
            'published_at' => now(),
            'share_key' => 'abcdef0123456789abcd',
        ]);

        $this->get(route('public.reports.show', 'abcdef0123456789abcd'))->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<script>bad()</script>', false)
            ->assertDontSee('<b>Bold</b>', false);
        $this->assertNotNull($report);
    }

    /** The page's #reportConfig JSON. */
    private function configOf(string $html): string
    {
        preg_match('~<script type="application/json" id="reportConfig">(.*?)</script>~s', $html, $match);

        return $match[1];
    }
}
