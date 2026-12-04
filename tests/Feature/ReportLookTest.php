<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Support\Reports\Look;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

/**
 * ReportLookTest
 *
 * A report's PDF design (ReportEditorController@updateLook, Look): its editors save the accent and cover pattern as
 * they pick them, bad choices are refused, an unsaved look reads as the defaults with a seed of the report's own, and
 * the PDF's config carries it, published or not.
 */
class ReportLookTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReports();
    }

    public function test_an_editor_saves_the_look(): void
    {
        $report = $this->report();

        $this->actingAs($this->owner)->postJson(route('reports.look', $report), ['palette' => 'ocean', 'pattern' => 'rings', 'seed' => 12345, 'pages' => false])
            ->assertOk()
            ->assertJsonPath('look.palette', 'ocean')
            ->assertJsonPath('look.seed', 12345);

        $this->assertSame(['palette' => 'ocean', 'color' => null, 'pattern' => 'rings', 'seed' => 12345, 'pages' => false], $report->fresh()->look);
    }

    public function test_a_custom_accent_keeps_its_colour(): void
    {
        $report = $this->report();

        $this->actingAs($this->owner)->postJson(route('reports.look', $report), ['palette' => 'custom', 'color' => '#AA3366', 'pattern' => 'flow', 'pages' => true])->assertOk();

        $look = Look::of($report->fresh());
        $this->assertSame('custom', $look['palette']);
        $this->assertSame('#aa3366', $look['color']);
    }

    public function test_bad_choices_are_refused(): void
    {
        $report = $this->report();
        $post = fn (array $data) => $this->actingAs($this->owner)->postJson(route('reports.look', $report), [...['palette' => 'ocean', 'pattern' => 'rings', 'pages' => true], ...$data]);

        $post(['palette' => 'neon'])->assertJsonValidationErrors('palette');
        $post(['palette' => 'custom'])->assertJsonValidationErrors('color');
        $post(['palette' => 'custom', 'color' => 'red'])->assertJsonValidationErrors('color');
        $post(['pattern' => 'bars'])->assertJsonValidationErrors('pattern');
        $post(['seed' => Look::MAX_SEED + 1])->assertJsonValidationErrors('seed');
        $this->assertNull($report->fresh()->look);
    }

    public function test_only_its_editors_change_the_look(): void
    {
        $report = $this->report();

        $this->actingAs($this->viewer())->postJson(route('reports.look', $report), ['palette' => 'ocean', 'pattern' => 'rings', 'pages' => true])->assertForbidden();
        $this->assertNull($report->fresh()->look);
    }

    public function test_an_unsaved_look_reads_as_the_defaults_with_the_reports_own_seed(): void
    {
        $report = $this->report();

        $look = Look::of($report);

        $this->assertSame(['palette' => 'surveyr', 'color' => null, 'pattern' => 'contours', 'seed' => hexdec(substr($report->hash, 0, 8)) & Look::MAX_SEED, 'pages' => true], $look);
    }

    public function test_a_reports_own_seed_stays_within_31_bits(): void
    {
        // a hash whose first character sets the top bit gave a float on 32-bit PHP
        $this->assertSame(0x7FFFFFFF, Look::seedFrom('ffffffff000000000000'));
        $this->assertSame(0x23F1C2D4, Look::seedFrom('a3f1c2d4000000000000'));
        $this->assertSame(0x23F1C2D4, Look::seedFrom('23f1c2d4000000000000'));
        $this->assertSame(0, Look::seedFrom(null));
    }

    public function test_a_stored_seed_above_the_cap_falls_back_to_the_reports_own(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->create(['look' => ['palette' => 'ocean', 'color' => null, 'pattern' => 'rings', 'seed' => 3000000000, 'pages' => true]]);

        $this->assertSame(Look::seedFrom($report->hash), Look::of($report)['seed']);
    }

    public function test_a_stored_look_that_no_longer_fits_falls_back_piece_by_piece(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->create(['look' => ['palette' => 'custom', 'color' => 'nope', 'pattern' => 'bars', 'seed' => -1, 'pages' => false]]);

        $look = Look::of($report);

        $this->assertSame('surveyr', $look['palette']);
        $this->assertNull($look['color']);
        $this->assertSame('contours', $look['pattern']);
        $this->assertSame(Look::seedFrom($report->hash), $look['seed']);
        $this->assertFalse($look['pages']);
    }

    public function test_the_pdf_config_carries_the_look_on_the_public_link(): void
    {
        $report = Report::factory()->by($this->owner)->on($this->form)->sections([['title' => 'Summary', 'body' => 'Text.']])->published()
            ->create(['share_key' => 'abcdef0123456789abcd', 'look' => ['palette' => 'berry', 'color' => null, 'pattern' => 'mosaic', 'seed' => 7, 'pages' => true]]);

        $html = $this->get(route('public.reports.show', 'abcdef0123456789abcd'))->assertOk()->getContent();
        preg_match('~<script type="application/json" id="reportConfig">(.*?)</script>~s', $html, $match);
        $config = json_decode($match[1], true);

        $this->assertSame(['palette' => 'berry', 'color' => null, 'pattern' => 'mosaic', 'seed' => 7, 'pages' => true], $config['pdf']['look']);
        $this->assertSame($report->hash, Report::withoutGlobalScopes()->first()->hash);
    }

    public function test_the_editor_shows_the_design_panel(): void
    {
        $report = $this->report();

        $this->actingAs($this->owner)->get(route('reports.edit', $report))
            ->assertOk()
            ->assertSee('data-studio-inspect="design"', false)
            ->assertSee(route('reports.look', $report), false);
    }
}
