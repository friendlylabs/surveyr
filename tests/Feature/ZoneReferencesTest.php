<?php

namespace Tests\Feature;

use App\Enums\SpaceRole;
use App\Enums\WorkspaceRole;
use App\Models\Form;
use App\Models\FormZone;
use App\Models\Space;
use App\Models\User;
use App\Models\Workspace;
use App\Models\Zone;
use App\Models\ZoneSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ZoneReferencesTest
 *
 * Which forms read which zone (ZoneReferences, form_zones): recorded on every save of a form, by the zone's hash or
 * a legacy form's code on any domain, with the sheet and the column names the links read; shown on the zone's page
 * and in its list, so renames and deletes can warn first.
 */
class ZoneReferencesTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $owner;

    private Zone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->workspace = Workspace::factory()->create();
        $this->owner = User::factory()->create();
        $this->workspace->addMember($this->owner, WorkspaceRole::Member);
        $this->owner->switchWorkspace($this->workspace);
        $this->zone = Zone::factory()->in($this->workspace)->by($this->owner)->legacy(7)->create(['name' => 'Schools']);
        ZoneSheet::factory()->for($this->zone)->columns(['Region', 'School'])->create(['name' => 'Tanzania']);
    }

    /** A dropdown question reading choices from a link. */
    private function question(string $name, string $url, string $value = 'School', string $label = 'School', string $path = ''): array
    {
        return ['type' => 'dropdown', 'name' => $name, 'choicesByUrl' => array_filter(['url' => $url, 'valueName' => $value, 'titleName' => $label, 'path' => $path])];
    }

    /** A form in the workspace with these questions. */
    private function form(array $elements, string $title = 'School visit'): Form
    {
        return Form::factory()->in($this->workspace)->create(['title' => $title, 'content' => ['pages' => [['name' => 'page1', 'elements' => $elements]]]]);
    }

    /** What's recorded for the form, by sheet. */
    private function recorded(Form $form): array
    {
        return FormZone::query()->where('form_id', $form->id)->orderBy('sheet')->get()
            ->map(fn (FormZone $reference) => [$reference->zone_id, $reference->sheet, $reference->columns])->all();
    }

    public function test_saving_a_form_records_the_sheet_and_columns_its_links_read(): void
    {
        $form = $this->form([
            $this->question('region', $this->zone->publicUrl().'?sheet=Tanzania&distinct=Region', '', '', 'values'),
            ['type' => 'panel', 'name' => 'more', 'elements' => [
                $this->question('school', $this->zone->publicUrl().'?sheet=Tanzania&search={region}&column=Region&sort_by=Pupils&sort_order=desc', 'Code', 'School'),
            ]],
            $this->question('elsewhere', 'https://example.com/api/countries'),
        ]);

        // one record per zone and sheet; unique values name only their column, not the value and label
        $this->assertSame([[$this->zone->id, 'Tanzania', ['Region', 'Pupils', 'Code', 'School']]], $this->recorded($form));
    }

    public function test_legacy_links_on_old_domains_and_whole_zone_links_count(): void
    {
        $form = $this->form([
            $this->question('a', 'https://forms.camara.org/api/zones/show/'.md5('7').'?sheet=Tanzania'),
            $this->question('b', 'https://forms.camara.org/p/zones/show/'.$this->zone->hash, 'Region', 'Region'),
            $this->question('c', 'https://forms.camara.org/api/zones/show/'.md5('404').'?sheet=Tanzania'),
        ]);

        // the unknown code is left out; the link without ?sheet= reads the whole zone
        $this->assertSame([
            [$this->zone->id, null, ['Region']],
            [$this->zone->id, 'Tanzania', ['School']],
        ], $this->recorded($form));
    }

    public function test_a_save_replaces_what_was_recorded_and_deleting_the_form_clears_it(): void
    {
        $form = $this->form([$this->question('school', $this->zone->publicUrl().'?sheet=Tanzania')]);
        $this->assertCount(1, $this->recorded($form));

        $form->update(['content' => ['pages' => [['name' => 'page1', 'elements' => [['type' => 'text', 'name' => 'q1']]]]]]);
        $this->assertSame([], $this->recorded($form));

        $form->update(['content' => ['pages' => [['name' => 'page1', 'elements' => [$this->question('school', $this->zone->publicUrl().'?sheet=Tanzania')]]]]]);
        $form->delete();
        $this->assertSame(0, FormZone::query()->count());
    }

    public function test_the_builders_autosave_records_the_links(): void
    {
        $form = $this->form([]);
        $space = Space::factory()->in($this->workspace)->withMember($this->owner, SpaceRole::Editor)->create();
        $form->spaces()->attach($space);

        $this->actingAs($this->owner)->postJson(route('forms.build.save', $form), [
            'revision' => (int) $form->fresh()->revision,
            'content' => ['pages' => [['name' => 'page1', 'elements' => [$this->question('school', $this->zone->publicUrl().'?sheet=Tanzania', 'School', 'Region')]]]],
        ])->assertOk();

        $this->assertSame([[$this->zone->id, 'Tanzania', ['School', 'Region']]], $this->recorded($form));
    }

    public function test_the_zone_page_and_list_show_the_forms_reading_it(): void
    {
        $this->form([$this->question('school', $this->zone->publicUrl().'?sheet=Tanzania')], 'School visit');
        $other = Workspace::factory()->create();
        Form::factory()->in($other)->create(['title' => 'Private elsewhere', 'content' => ['pages' => [['name' => 'p', 'elements' => [
            $this->question('school', $this->zone->publicUrl().'?sheet=Tanzania', 'Region', 'Region'),
        ]]]]]);

        $workbook = $this->actingAs($this->owner)->get(route('zones.show', $this->zone))->assertOk()
            ->assertSee(__('Read now by :count forms: :forms.', ['count' => 2, 'forms' => 'A form in another workspace, School visit']))
            ->viewData('workbook');

        // another workspace's form is counted, without its title or page
        $this->assertSame([
            ['form' => 'A form in another workspace', 'url' => null, 'sheet' => 'Tanzania', 'columns' => ['Region']],
            ['form' => 'School visit', 'url' => route('forms.show', Form::withoutGlobalScopes()->where('title', 'School visit')->first()), 'sheet' => 'Tanzania', 'columns' => ['School']],
        ], $workbook['usage']);

        $this->actingAs($this->owner)->get(route('zones'))->assertOk()->assertSee('used by 2 forms');
    }

    public function test_the_command_records_forms_written_around_the_model(): void
    {
        $form = $this->form([]);
        DB::table('forms')->where('id', $form->id)->update(['content' => json_encode(['pages' => [['name' => 'p', 'elements' => [
            $this->question('school', $this->zone->publicUrl().'?sheet=Tanzania'),
        ]]]])]);
        $this->assertSame([], $this->recorded($form));

        $this->artisan('zones:index-forms')->assertSuccessful();

        $this->assertSame([[$this->zone->id, 'Tanzania', ['School']]], $this->recorded($form));
    }
}
