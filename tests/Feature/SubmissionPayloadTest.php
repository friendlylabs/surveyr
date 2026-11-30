<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\Submission;
use App\Models\SubmissionPayload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SubmissionPayloadTest
 *
 * A response's answers live in their own table (SubmissionPayload), one row per response: written with it, read back as
 * $submission->data, joined in only by queries that need them (withAnswers), and deleted with it.
 */
class SubmissionPayloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_answers_are_kept_apart_and_read_back_as_data(): void
    {
        $this->assertFalse(Schema::hasColumn('submissions', 'data'));
        $submission = Submission::factory()->to(Form::factory()->create())->create(['data' => ['village' => 'Moshi']]);

        $this->assertSame(['village' => 'Moshi'], SubmissionPayload::findOrFail($submission->id)->data);
        $this->assertSame(['village' => 'Moshi'], Submission::findOrFail($submission->id)->data);

        $submission->data = ['village' => 'Arusha'];
        $submission->save();
        $this->assertSame(['village' => 'Arusha'], $submission->fresh()->data);
        $this->assertSame(1, SubmissionPayload::count());
    }

    public function test_only_queries_that_need_the_answers_carry_them(): void
    {
        $form = Form::factory()->create();
        Submission::factory()->to($form)->create(['data' => ['village' => 'Moshi']]);

        $plain = $form->submissions()->first();
        $this->assertArrayNotHasKey('data', $plain->getAttributes());

        $joined = $form->submissions()->withAnswers()->where('data->village', 'Moshi')->first();
        $this->assertArrayHasKey('data', $joined->getAttributes());
        $this->assertSame(['village' => 'Moshi'], $joined->data);
        // joining twice changes nothing
        $this->assertSame(1, $form->submissions()->withAnswers()->withAnswers()->count());
    }

    public function test_deleting_a_response_deletes_its_answers(): void
    {
        $submission = Submission::factory()->to(Form::factory()->create())->create();

        $submission->delete();

        $this->assertSame(0, DB::table('submission_payloads')->count());
    }
}
