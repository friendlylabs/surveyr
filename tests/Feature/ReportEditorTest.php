<?php

namespace Tests\Feature;

use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

/**
 * ReportEditorTest
 *
 * The report editor (ReportEditorController, ReportFormsController): sections and charts in the draft, publishing
 * and discarding, the report's forms and their filters, the named queries, and the data queries run on.
 */
class ReportEditorTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReports();
    }

    /** The report's draft sections, fresh from the database. */
    private function sections(Report $report): array
    {
        return $report->fresh()->draftDocument()['sections'];
    }

    public function test_the_editor_draws_the_draft_for_its_editors_only(): void
    {
        $this->respond(['source' => 'bh']);
        $report = $this->report([$this->chartsSection()]);

        $this->actingAs($this->owner)->get(route('reports.edit', $report))
            ->assertOk()
            ->assertSee('Sources')
            ->assertSee('Water source')
            ->assertSee('Add section');
        $this->actingAs($this->viewer())->get(route('reports.edit', $report))->assertForbidden();
    }

    public function test_sections_are_added_where_asked_copied_reordered_and_removed(): void
    {
        $report = $this->report();

        $this->actingAs($this->owner)->postJson(route('reports.sections.store', $report))->assertOk();
        $this->actingAs($this->owner)->postJson(route('reports.sections.store', $report), ['title' => 'Last'])->assertOk();
        $first = $this->sections($report)[0]['id'];
        $response = $this->actingAs($this->owner)->postJson(route('reports.sections.store', $report), ['title' => 'Middle', 'after' => $first])->assertOk();
        $this->assertSame(['', 'Middle', 'Last'], array_column($this->sections($report), 'title'));
        // the editor comes back with the new section selected
        $this->assertSame(route('reports.edit', $report).'#section-'.$this->sections($report)[1]['id'], $response->json('redirect'));

        $this->actingAs($this->owner)->postJson(route('reports.sections.duplicate', [$report, $first]))->assertOk();
        $sections = $this->sections($report);
        $this->assertCount(4, $sections);
        $this->assertNotSame($first, $sections[1]['id']);

        $ids = array_column($sections, 'id');
        $this->actingAs($this->owner)->postJson(route('reports.sections.order', $report), ['sections' => array_reverse($ids)])->assertOk();
        $this->assertSame(array_reverse($ids), array_column($this->sections($report), 'id'));
        // an order that doesn't name every section, once each, is refused
        $this->actingAs($this->owner)->postJson(route('reports.sections.order', $report), ['sections' => [$first]])
            ->assertJsonValidationErrors(['sections' => 'The report changed meanwhile; reload the page.']);

        $this->actingAs($this->owner)->postJson(route('reports.sections.destroy', [$report, $first]))->assertOk();
        $this->assertNotContains($first, array_column($this->sections($report), 'id'));
    }

    public function test_the_studio_names_a_section_it_draws_at_once_and_saves_it_behind(): void
    {
        $report = $this->report([['id' => 'aa000001', 'title' => 'First', 'body' => '', 'charts' => []]]);

        $this->actingAs($this->owner)->postJson(route('reports.sections.store', $report), ['id' => 'bb000002', 'inline' => 1])
            ->assertOk()
            ->assertJsonMissingPath('redirect');
        $this->assertSame(['aa000001', 'bb000002'], array_column($this->sections($report), 'id'));

        // an id already in the report, or not 8 hex characters, is refused
        $this->actingAs($this->owner)->postJson(route('reports.sections.store', $report), ['id' => 'bb000002', 'inline' => 1])
            ->assertJsonValidationErrors(['id' => 'That section is already in the report.']);
        $this->actingAs($this->owner)->postJson(route('reports.sections.store', $report), ['id' => 'nothex!!', 'inline' => 1])
            ->assertJsonValidationErrors(['id']);
        $this->assertCount(2, $this->sections($report));
    }

    public function test_the_preview_shows_the_draft_to_its_editors_without_publishing_it(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->create([
            'content' => ['sections' => [['title' => 'Published words', 'body' => '']]],
            'draft' => ['sections' => [['title' => 'Draft words', 'body' => '']]],
            'published_at' => now(),
        ]);

        $this->actingAs($this->owner)->get(route('reports.preview', $report))
            ->assertOk()
            ->assertSee('Draft words')
            ->assertDontSee('Published words')
            ->assertSee('Back to editor');
        $this->assertSame('Published words', $report->fresh()->publishedDocument()['sections'][0]['title']);
        $this->actingAs($this->viewer())->get(route('reports.preview', $report))->assertForbidden();
    }

    public function test_publish_rests_while_the_report_is_published_as_it_stands(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->sections([['id' => 'aa000001', 'title' => 'Same', 'body' => '']])->published()->create();
        $publish = fn () => preg_match('~<button type="submit" form="publishReport" class="([^"]+)"[^>]*?(disabled)?~', $this->actingAs($this->owner)->get(route('reports.edit', $report))->getContent(), $match) ? $match : [];

        $this->assertStringContainsString('pc-btn-secondary', $publish()[1]);
        $this->actingAs($this->owner)->postJson(route('reports.sections.update', [$report, 'aa000001']), ['title' => 'Changed', 'inline' => 1]);
        $this->assertStringContainsString('pc-btn-primary', $publish()[1]);
    }

    public function test_titles_and_text_typed_in_place_save_without_leaving_the_page(): void
    {
        $report = $this->report([['id' => 'aa000001', 'title' => 'Old', 'body' => 'Keep me', 'charts' => []]]);

        $this->actingAs($this->owner)->postJson(route('reports.sections.update', [$report, 'aa000001']), ['title' => ' New title ', 'inline' => 1])
            ->assertOk()
            ->assertJsonMissingPath('redirect');
        $this->actingAs($this->owner)->postJson(route('reports.sections.update', [$report, 'aa000001']), ['body' => "One.\r\n\r\nTwo.", 'inline' => 1])->assertOk();

        $this->assertSame(['New title', "One.\n\nTwo."], [$this->sections($report)[0]['title'], $this->sections($report)[0]['body']]);
        $this->assertTrue($report->fresh()->hasUnpublishedChanges());
    }

    public function test_an_unknown_section_is_not_found(): void
    {
        $report = $this->report();

        $this->actingAs($this->owner)->postJson(route('reports.sections.update', [$report, 'deadbeef']), ['title' => 'x'])->assertNotFound();
    }

    public function test_a_chart_is_added_edited_moved_and_removed(): void
    {
        $report = $this->report([['id' => 'aa000001', 'title' => 'Charts', 'body' => '', 'charts' => []]]);

        $this->actingAs($this->owner)->postJson(route('reports.charts.store', [$report, 'aa000001']), ['form' => $this->form->hash, 'kind' => 'question', 'question' => 'source', 'visual' => 'donut'])->assertOk();
        $this->actingAs($this->owner)->postJson(route('reports.charts.store', [$report, 'aa000001']), ['form' => $this->form->hash, 'kind' => 'question', 'question' => 'size', 'title' => 'People'])->assertOk();
        $charts = $this->sections($report)[0]['charts'];
        $this->assertSame([$this->form->hash, 'question', 'source', 'donut'], [$charts[0]['form'], $charts[0]['kind'], $charts[0]['rules']['question'], $charts[0]['rules']['visual']]);
        $this->assertSame('People', $charts[1]['title']);

        $this->actingAs($this->owner)->postJson(route('reports.charts.update', [$report, $charts[0]['id']]), ['kind' => 'question', 'question' => 'source', 'visual' => 'bar'])->assertOk();
        $this->actingAs($this->owner)->postJson(route('reports.charts.move', [$report, $charts[0]['id']]), ['direction' => 'down'])->assertOk();
        $moved = $this->sections($report)[0]['charts'];
        $this->assertSame([$charts[1]['id'], $charts[0]['id']], array_column($moved, 'id'));
        $this->assertSame('bar', $moved[1]['rules']['visual']);

        $this->actingAs($this->owner)->postJson(route('reports.charts.destroy', [$report, $charts[1]['id']]))->assertOk();
        $this->assertSame([$charts[0]['id']], array_column($this->sections($report)[0]['charts'], 'id'));
    }

    public function test_files_and_free_text_arent_charted_in_reports(): void
    {
        $report = $this->report([['id' => 'aa000001', 'title' => 'Charts', 'body' => '', 'charts' => []]]);

        foreach (['photo', 'notes'] as $question) {
            $this->actingAs($this->owner)->postJson(route('reports.charts.store', [$report, 'aa000001']), ['form' => $this->form->hash, 'kind' => 'question', 'question' => $question])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['question' => 'Pick a question this form can chart.']);
        }
        $this->assertSame([], $this->sections($report)[0]['charts']);
    }

    public function test_a_chart_must_be_of_one_of_the_reports_forms(): void
    {
        $other = $this->surveyForm('Clinic survey');
        $report = $this->report([['id' => 'aa000001', 'title' => 'Charts', 'body' => '', 'charts' => []]]);

        $this->actingAs($this->owner)->postJson(route('reports.charts.store', [$report, 'aa000001']), ['form' => $other->hash, 'kind' => 'question', 'question' => 'source'])
            ->assertJsonValidationErrors(['question' => 'Pick one of the report\'s forms.']);
    }

    public function test_the_visual_switched_on_a_card_is_kept_when_the_chart_can_take_it(): void
    {
        $report = $this->report([$this->chartsSection()]);

        $this->actingAs($this->owner)->postJson(route('reports.charts.visual', [$report, 'cc000001']), ['visual' => 'donut'])
            ->assertOk()
            ->assertJsonMissingPath('redirect');
        $this->assertSame('donut', $this->sections($report)[0]['charts'][0]['rules']['visual']);

        $this->actingAs($this->owner)->postJson(route('reports.charts.visual', [$report, 'cc000001']), ['visual' => 'heat'])
            ->assertJsonValidationErrors(['visual' => 'This chart can\'t be shown that way.']);
        $this->assertSame('donut', $this->sections($report)[0]['charts'][0]['rules']['visual']);
    }

    public function test_a_reader_who_cant_edit_cant_change_the_draft(): void
    {
        $report = $this->report();

        $this->actingAs($this->viewer())->postJson(route('reports.sections.store', $report), ['title' => 'Mine'])->assertForbidden();
        $this->assertSame([], $this->sections($report));
    }

    public function test_publishing_copies_the_draft_and_keeps_answers_to_the_texts_queries(): void
    {
        $report = $this->report([['title' => 'Count', 'body' => 'We heard from query:{water_survey | count} homes.']]);

        $this->actingAs($this->owner)->postJson(route('reports.publish', $report), [
            'answers' => json_encode(['water_survey | count' => " 12\n ", 'not asked' => '99']),
        ])->assertOk();

        $report->refresh();
        $this->assertNotNull($report->published_at);
        $this->assertSame('Count', $report->publishedDocument()['sections'][0]['title']);
        $this->assertSame(['water_survey | count' => '12'], $report->answers);
        $this->assertFalse($report->hasUnpublishedChanges());
    }

    public function test_publishing_from_the_studio_keeps_the_editor_open(): void
    {
        $report = $this->report([['id' => 'aa000001', 'title' => 'Ready', 'body' => '']]);

        $this->actingAs($this->owner)->postJson(route('reports.publish', $report), ['answers' => '{}', 'inline' => 1])
            ->assertOk()
            ->assertJsonMissingPath('redirect');
        $this->assertNotNull($report->fresh()->published_at);
    }

    public function test_the_play_button_previews_changes_or_opens_the_report_when_theres_nothing_new(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->sections([['id' => 'aa000001', 'title' => 'Same', 'body' => '']])->published()->create();
        // the play button's tag
        $play = fn () => preg_match('~<a [^>]*data-studio-preview[^>]*>~', $this->actingAs($this->owner)->get(route('reports.edit', $report))->getContent(), $match) ? $match[0] : '';

        $this->assertStringContainsString('href="'.route('reports.show', $report).'"', $play());
        $this->assertStringContainsString('target="_blank"', $play());
        $this->actingAs($this->owner)->postJson(route('reports.sections.update', [$report, 'aa000001']), ['title' => 'Changed', 'inline' => 1]);
        $this->assertStringContainsString('href="'.route('reports.preview', $report).'"', $play());
        $this->assertStringNotContainsString('target="_blank"', $play());
    }

    public function test_discarding_puts_the_draft_back_to_whats_published(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->create([
            'content' => ['sections' => [['id' => 'aaaaaaaa', 'title' => 'Published', 'body' => '']]],
            'draft' => ['sections' => [['id' => 'aaaaaaaa', 'title' => 'Changed', 'body' => '']]],
            'published_at' => now(),
        ]);

        $this->actingAs($this->owner)->postJson(route('reports.discard', $report))->assertOk();
        $this->assertSame('Published', $this->sections($report)[0]['title']);
    }

    public function test_charts_count_through_the_forms_filters(): void
    {
        $this->respond(['source' => 'bh'], null, ['created_at' => '2026-01-10 10:00:00']);
        $this->respond(['source' => 'rv'], null, ['created_at' => '2026-03-10 10:00:00']);
        $this->respond(['source' => 'bh'], null, ['archived_at' => now()]);
        $report = $this->report([$this->chartsSection()]);

        $this->actingAs($this->owner)->postJson(route('reports.forms.update', [$report, $this->form->hash]), [
            'filters' => json_encode(['from' => '2026-03-01', 'rules' => [['question' => 'nowhere', 'operator' => 'empty']]]),
        ])->assertOk();

        $pivot = $report->fresh()->forms->first()->pivot;
        // unknown questions dropped
        $this->assertSame(['from' => '2026-03-01', 'to' => null, 'rules' => []], $pivot->filters);
        $summary = $this->actingAs($this->owner)->get(route('reports.edit', $report))->viewData('summaries')['cc000001'];
        $this->assertSame(1, $summary['total']);
    }

    public function test_forms_are_added_renamed_and_taken_out_with_their_charts(): void
    {
        $second = $this->surveyForm('Clinic survey');
        $report = $this->report([$this->chartsSection()]);

        $this->actingAs($this->owner)->postJson(route('reports.forms.store', $report), ['form' => $second->hash])->assertOk();
        $this->actingAs($this->owner)->postJson(route('reports.forms.store', $report), ['form' => $second->hash])
            ->assertJsonValidationErrors(['form' => 'Clinic survey is already in this report.']);
        $this->assertSame(['form', 'clinic_survey'], $report->fresh()->forms->pluck('pivot.alias')->all());

        $this->actingAs($this->owner)->postJson(route('reports.forms.update', [$report, $second->hash]), ['alias' => 'clinics'])->assertOk();
        $this->actingAs($this->owner)->postJson(route('reports.forms.update', [$report, $second->hash]), ['alias' => 'count'])
            ->assertJsonValidationErrors(['alias']);
        $this->actingAs($this->owner)->postJson(route('reports.forms.update', [$report, $second->hash]), ['alias' => 'FORM'])
            ->assertJsonValidationErrors(['alias' => 'Another form or query has that name.']);
        $this->assertSame('clinics', $report->fresh()->forms->last()->pivot->alias);

        $this->actingAs($this->owner)->postJson(route('reports.forms.destroy', [$report, $this->form->hash]))->assertOk();
        $this->assertSame([$second->id], $report->fresh()->forms->pluck('id')->all());
        $this->assertSame([], $this->sections($report)[0]['charts']);
        // the last form stays
        $this->actingAs($this->owner)->postJson(route('reports.forms.destroy', [$report, $second->hash]))
            ->assertJsonValidationErrors(['form' => 'A report draws on at least one form.']);
    }

    public function test_a_form_the_user_cant_see_cant_be_added(): void
    {
        $hidden = $this->surveyForm('Secret survey', $this->member());
        $report = $this->report();

        $this->actingAs($this->owner)->postJson(route('reports.forms.store', $report), ['form' => $hidden->hash])
            ->assertJsonValidationErrors(['form' => 'Pick a form you can see.']);
    }

    public function test_named_queries_are_saved_with_their_names_checked(): void
    {
        $report = $this->report();

        $this->actingAs($this->owner)->postJson(route('reports.queries', $report), ['queries' => [
            ['name' => 'adults', 'svql' => 'form | filter size >= 2'],
            ['name' => '', 'svql' => ''],
        ]])->assertOk();
        $this->assertSame([['name' => 'adults', 'svql' => 'form | filter size >= 2']], $report->fresh()->queryList());

        foreach (['form' => 'Another form or query has that name.', 'filter' => null, '9lives' => null] as $name => $message) {
            $response = $this->actingAs($this->owner)->postJson(route('reports.queries', $report), ['queries' => [['name' => $name, 'svql' => 'form | count']]])->assertUnprocessable();
            $message ? $response->assertJsonValidationErrors(['queries.0.name' => $message]) : $response->assertJsonValidationErrors(['queries.0.name']);
        }
    }

    public function test_the_data_has_each_forms_filtered_answers_for_its_readers_only(): void
    {
        $this->respond(['source' => 'bh', 'size' => 4]);
        $this->respond(['source' => 'rv'], null, ['archived_at' => now()]);
        $report = $this->report();
        $report->queries = [['name' => 'homes', 'svql' => 'form | count']];
        $report->save();

        $this->actingAs($this->viewer())->getJson(route('reports.data', $report))
            ->assertOk()
            ->assertJsonPath('sources.0.name', 'form')
            ->assertJsonPath('sources.0.total', 1)
            ->assertJsonPath('sources.0.data', [['source' => 'bh', 'size' => 4]])
            ->assertJsonPath('expressions.0.name', 'homes');
        $this->actingAs($this->member())->getJson(route('reports.data', $report))->assertForbidden();
    }
}
