<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Support\Reports\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsReports;
use Tests\TestCase;

/**
 * RichTextTest
 *
 * A section's rich text (RichText, the Markdown subset the editor writes): plain text reads as before, marks wrap text
 * and live numbers alike, lists and safe links come through, and nothing the author types becomes markup of its own.
 */
class RichTextTest extends TestCase
{
    use BuildsReports, RefreshDatabase;

    private function html(string $body, ?array $answers = null): string
    {
        return (string) RichText::html($body, $answers);
    }

    public function test_plain_text_reads_as_paragraphs_with_its_line_breaks(): void
    {
        $this->assertSame(
            '<p class="pc-report-text">One<br>'."\n".'two</p><p class="pc-report-text">Three with snake_case and a_b_c.</p>',
            $this->html("One\ntwo\n\nThree with snake_case and a_b_c."),
        );
    }

    public function test_marks_wrap_text_and_live_numbers(): void
    {
        $html = $this->html('Enrol **query:{students} students**, _hold_ ++many++ ~~few~~.', ['students' => '99,498']);

        $this->assertStringContainsString('<strong><span class="pc-report-query" data-report-query="students">99,498</span> students</strong>', $html);
        $this->assertStringContainsString('<em>hold</em> <u>many</u> <s>few</s>', $html);
    }

    public function test_lists_come_through_with_their_items(): void
    {
        $html = $this->html("- _Dar es Salaam_ leads\n- Ruvuma **last**\n\n3. three\n4. four");

        $this->assertStringContainsString('<ul class="pc-report-text pc-report-list"><li><em>Dar es Salaam</em> leads</li><li>Ruvuma <strong>last</strong></li></ul>', $html);
        $this->assertStringContainsString('<ol class="pc-report-text pc-report-list" start="3"><li>three</li><li>four</li></ol>', $html);
    }

    public function test_a_block_mixing_list_lines_and_text_stays_a_paragraph(): void
    {
        $this->assertSame('<p class="pc-report-text">Intro<br>'."\n".'- not a list</p>', $this->html("Intro\n- not a list"));
    }

    public function test_links_open_in_a_new_tab_and_only_safe_addresses_link(): void
    {
        $html = $this->html('The [guide](https://example.org/m), [mail](mailto:a@b.co) and [bad](javascript:alert(1)).');

        $this->assertStringContainsString('<a href="https://example.org/m" target="_blank" rel="noopener noreferrer nofollow">guide</a>', $html);
        $this->assertStringContainsString('<a href="mailto:a@b.co" target="_blank" rel="noopener noreferrer nofollow">mail</a>', $html);
        $this->assertStringContainsString('[bad](javascript:alert(1))', $html);
        $this->assertStringNotContainsString('href="javascript', $html);
    }

    public function test_typed_html_is_escaped_and_open_or_escaped_marks_stay_text(): void
    {
        $html = $this->html('<script>alert(1)</script> **unclosed and \*kept\* and \- dash');

        $this->assertSame('<p class="pc-report-text">&lt;script&gt;alert(1)&lt;/script&gt; **unclosed and *kept* and - dash</p>', $html);
    }

    public function test_a_live_numbers_query_is_kept_whole_whatever_it_holds(): void
    {
        $html = $this->html('query:{a | filter x == "**"} **bold**');

        $this->assertStringContainsString('data-report-query="a | filter x == &quot;**&quot;"', $html);
        $this->assertStringContainsString('<strong>bold</strong>', $html);
    }

    public function test_the_editor_gets_chips_that_cant_be_typed_into(): void
    {
        $this->assertStringContainsString('contenteditable="false">…</span>', (string) RichText::html('query:{schools}', null, editing: true));
    }

    public function test_the_public_link_shows_the_formatted_text(): void
    {
        $this->setUpReports();
        Report::factory()->by($this->owner)->on($this->form)
            ->sections([['title' => 'Summary', 'body' => "We heard **a lot**.\n\n- one\n- two\n\n[More](https://example.org)"]])
            ->published()->create(['share_key' => 'abcdef0123456789abcd']);

        $this->get(route('public.reports.show', 'abcdef0123456789abcd'))
            ->assertOk()
            ->assertSee('We heard <strong>a lot</strong>.', false)
            ->assertSee('<li>one</li><li>two</li>', false)
            ->assertSee('<a href="https://example.org" target="_blank" rel="noopener noreferrer nofollow">More</a>', false);
    }
}
