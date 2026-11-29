<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\Zone;
use App\Models\ZoneChange;
use App\Models\ZoneRow;
use App\Models\ZoneSheet;
use App\Support\Zones\ZoneFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ZoneChangesTest
 *
 * Saving a zone edited in the browser (ZoneChangesController, ZoneChanges, ZoneSheetChanges): batches of the sheet
 * library's ops, each naming its sheet: cell, row and column edits checked against their columns' types; edits to
 * cells someone else changed refused with the value now; sheets added, renamed, frozen, reset and deleted; who may
 * save; others' batches read back since a version; and the public link following the saved data.
 */
class ZoneChangesTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $owner;

    private Zone $zone;

    private ZoneSheet $sheet;

    /** The sheet's hash, as every op names it. */
    private string $s;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ZoneFeed::DISK);
        $this->workspace = Workspace::factory()->create();
        $this->owner = $this->member();
        $this->zone = Zone::factory()->in($this->workspace)->by($this->owner)->create();
        $this->sheet = ZoneSheet::factory()->for($this->zone)->create([
            'name' => 'Schools',
            'columns' => [
                ['key' => 'name0001', 'name' => 'Name', 'type' => 'text', 'public' => true],
                ['key' => 'pupils01', 'name' => 'Pupils', 'type' => 'number', 'public' => true],
                ['key' => 'level001', 'name' => 'Level', 'type' => 'choice', 'options' => ['Primary', 'Secondary'], 'public' => true],
            ],
        ]);
        $this->s = $this->sheet->hash;
        ZoneRow::factory()->for($this->sheet, 'sheet')->create(['hash' => str_repeat('a', 20), 'position' => 1, 'cells' => ['name0001' => 'Moi', 'pupils01' => 900]]);
    }

    /** A workspace member with the given workspace role. */
    private function member(WorkspaceRole $role = WorkspaceRole::Member): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    /** Saves a batch as the user. */
    private function save(array $ops, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->owner)->postJson(route('zones.changes.store', $this->zone), ['ops' => $ops]);
    }

    /** A set op on the sheet's first row. */
    private function set(string $col, mixed $value, mixed $previous, ?string $row = null): array
    {
        return ['op' => 'set', 'sheet' => $this->s, 'row' => $row ?? str_repeat('a', 20), 'col' => $col, 'value' => $value, 'previous' => $previous];
    }

    /** A row's stored cells. */
    private function cells(string $hash, ?ZoneSheet $sheet = null): array
    {
        return ZoneRow::query()->where('sheet_id', ($sheet ?? $this->sheet)->id)->where('hash', $hash)->firstOrFail()->cells;
    }

    public function test_edits_save_and_are_kept_under_the_zones_next_version(): void
    {
        $new = str_repeat('b', 20);

        $this->save([
            $this->set('pupils01', 950, 900),
            ['op' => 'insertRows', 'sheet' => $this->s, 'rows' => [['hash' => $new, 'position' => 2, 'cells' => ['name0001' => 'Bwiru']]]],
            $this->set('level001', 'Secondary', null, $new),
        ])->assertOk()->assertExactJson(['version' => 2, 'applied' => 3, 'rejected' => []]);

        $this->assertSame(['name0001' => 'Moi', 'pupils01' => 950], $this->cells(str_repeat('a', 20)));
        $this->assertSame(['name0001' => 'Bwiru', 'level001' => 'Secondary'], $this->cells($new));
        $this->assertSame(2, $this->zone->fresh()->version);
        $change = ZoneChange::query()->firstOrFail();
        $this->assertSame([$this->zone->id, 2, $this->owner->id, 3], [$change->zone_id, $change->version, $change->user_id, count($change->ops)]);
        // the public link follows
        $this->getJson($this->zone->publicUrl('Schools'))->assertJsonPath('0.Pupils', '950');
    }

    public function test_values_must_fit_their_columns(): void
    {
        $this->save([
            $this->set('pupils01', 'lots', 900),
            $this->set('level001', 'University', null),
            $this->set('name0001', str_repeat('x', 2001), 'Moi'),
            $this->set('name0001', 'Moi Primary', 'Moi'),
        ])->assertOk()
            ->assertJsonPath('applied', 1)
            ->assertJsonPath('rejected', [['index' => 0, 'reason' => 'invalid'], ['index' => 1, 'reason' => 'invalid'], ['index' => 2, 'reason' => 'invalid']]);
    }

    public function test_a_type_change_and_its_converted_values_save_together_either_way(): void
    {
        $this->save([
            $this->set('pupils01', '900', 900),
            ['op' => 'updateColumn', 'sheet' => $this->s, 'key' => 'pupils01', 'changes' => ['type' => 'text'], 'previous' => ['type' => 'number']],
        ])->assertJsonPath('applied', 2);
        $this->save([
            ['op' => 'updateColumn', 'sheet' => $this->s, 'key' => 'pupils01', 'changes' => ['type' => 'number'], 'previous' => ['type' => 'text']],
            $this->set('pupils01', 900, '900'),
        ])->assertJsonPath('applied', 2);

        $this->assertSame(900, $this->cells(str_repeat('a', 20))['pupils01']);
    }

    public function test_an_edit_to_a_cell_someone_else_changed_is_refused_with_its_value_now(): void
    {
        $editor = $this->member();
        $this->zone->editors()->attach($editor);
        $this->save([$this->set('pupils01', 950, 900)], $editor)->assertOk();

        $this->save([$this->set('pupils01', 1000, 900)])
            ->assertExactJson(['version' => 2, 'applied' => 0, 'rejected' => [['index' => 0, 'reason' => 'conflict', 'current' => 950]]]);
    }

    public function test_sheets_are_added_with_rows_renamed_frozen_and_deleted(): void
    {
        $uganda = str_repeat('c', 20);
        $this->save([
            ['op' => 'addSheet', 'sheet' => $uganda, 'name' => 'Uganda', 'position' => 1, 'columns' => [['key' => 'town0001', 'name' => 'Town', 'type' => 'text', 'public' => true]], 'frozenColumns' => 0],
            ['op' => 'insertRows', 'sheet' => $uganda, 'rows' => [['hash' => str_repeat('d', 20), 'position' => 1, 'cells' => ['town0001' => 'Gulu']]]],
            ['op' => 'renameSheet', 'sheet' => $this->s, 'name' => 'Kenya', 'previous' => 'Schools'],
            ['op' => 'freezeSheet', 'sheet' => $this->s, 'value' => 1, 'previous' => 0],
        ])->assertOk()->assertJsonPath('applied', 4);

        $added = $this->zone->sheets()->where('hash', $uganda)->firstOrFail();
        $this->assertSame(['Town'], array_column($added->columns, 'name'));
        $this->assertSame(['town0001' => 'Gulu'], $this->cells(str_repeat('d', 20), $added));
        $this->assertSame(['Kenya', 1], [$this->sheet->fresh()->name, $this->sheet->fresh()->frozen_columns]);
        $this->getJson($this->zone->publicUrl())->assertJsonPath('Uganda.0.Town', 'Gulu')->assertJsonPath('Kenya.0.Name', 'Moi');

        // names are unique; a zone keeps at least one sheet
        $this->save([['op' => 'renameSheet', 'sheet' => $uganda, 'name' => 'Kenya', 'previous' => 'Uganda']])
            ->assertJsonPath('rejected', [['index' => 0, 'reason' => 'invalid']]);
        $this->save([['op' => 'deleteSheet', 'sheet' => $this->s]])->assertJsonPath('applied', 1);
        $this->save([['op' => 'deleteSheet', 'sheet' => $uganda]])->assertJsonPath('rejected', [['index' => 0, 'reason' => 'invalid']]);
        $this->assertSame(['Uganda'], $this->zone->sheets()->pluck('name')->all());
        $this->assertDatabaseMissing('zone_rows', ['hash' => str_repeat('a', 20)]);
    }

    public function test_a_reset_sheet_takes_new_columns_and_rows(): void
    {
        $this->save([
            ['op' => 'resetSheet', 'sheet' => $this->s, 'columns' => [['key' => 'ward0001', 'name' => 'Ward', 'type' => 'text', 'public' => true]]],
            ['op' => 'insertRows', 'sheet' => $this->s, 'rows' => [['hash' => str_repeat('e', 20), 'position' => 1, 'cells' => ['ward0001' => 'Ilala']]]],
        ])->assertJsonPath('applied', 2);

        $this->assertSame(['Ward'], array_column($this->sheet->fresh()->columns, 'name'));
        $this->assertSame(1, $this->sheet->rows()->count());
        $this->getJson($this->zone->publicUrl('Schools'))->assertExactJson([['Ward' => 'Ilala']]);
    }

    public function test_more_than_twenty_sheets_are_refused(): void
    {
        $ops = collect(range(1, 20))->map(fn ($index) => ['op' => 'addSheet', 'sheet' => str_pad(dechex($index), 20, 'f', STR_PAD_LEFT), 'name' => "S{$index}", 'position' => $index, 'columns' => []])->all();

        $this->save($ops)->assertJsonPath('applied', 19)->assertJsonPath('rejected.0.index', 19);
    }

    public function test_edits_to_deleted_rows_or_sheets_are_gone(): void
    {
        $this->save([['op' => 'deleteRows', 'sheet' => $this->s, 'rows' => [['hash' => str_repeat('a', 20)]]]])->assertJsonPath('applied', 1);
        $this->save([$this->set('name0001', 'Late', 'Moi')])->assertJsonPath('rejected', [['index' => 0, 'reason' => 'gone']]);
        $this->save([['op' => 'set', 'sheet' => str_repeat('9', 20), 'row' => str_repeat('a', 20), 'col' => 'name0001', 'value' => 'x', 'previous' => null]])
            ->assertJsonPath('rejected', [['index' => 0, 'reason' => 'gone']]);
    }

    public function test_a_malformed_batch_is_refused_whole(): void
    {
        $this->save([['op' => 'set', 'row' => str_repeat('a', 20), 'col' => 'name0001', 'value' => 'x']])->assertUnprocessable();
        $this->save([['op' => 'drop table', 'sheet' => $this->s]])->assertUnprocessable();
        $this->save([['op' => 'addSheet', 'sheet' => 'not-a-hash', 'name' => 'x', 'position' => 1]])->assertUnprocessable();

        $this->assertSame(1, $this->zone->fresh()->version);
    }

    public function test_only_its_owner_editors_and_managers_save_and_everyone_reads(): void
    {
        $viewer = $this->member();

        $this->save([$this->set('name0001', 'Moi', 'Moi')], $viewer)->assertForbidden();
        $this->save([$this->set('name0001', 'Moi', 'Moi')], $this->member(WorkspaceRole::Admin))->assertOk();
        $this->actingAs($viewer)->getJson(route('zones.changes', [$this->zone, 'since' => 1]))->assertOk();
    }

    public function test_others_batches_are_read_back_since_a_version(): void
    {
        $this->save([$this->set('pupils01', 950, 900)]);
        $this->save([['op' => 'renameSheet', 'sheet' => $this->s, 'name' => 'Kenya', 'previous' => 'Schools']]);

        $this->actingAs($this->owner)->getJson(route('zones.changes', [$this->zone, 'since' => 1]))
            ->assertOk()->assertJsonPath('version', 3)->assertJsonCount(2, 'changes')
            ->assertJsonPath('changes.1.ops.0.op', 'renameSheet');
        $this->actingAs($this->owner)->getJson(route('zones.changes', [$this->zone, 'since' => 3]))->assertExactJson(['version' => 3, 'changes' => []]);

        // the zone changed outside the sheet (its settings), or batches were pruned: the page loads the zone again
        $this->zone->touchVersion();
        $this->actingAs($this->owner)->getJson(route('zones.changes', [$this->zone, 'since' => 3]))->assertJsonPath('reload', true);
    }

    public function test_the_zone_page_hands_the_browser_every_sheet(): void
    {
        ZoneSheet::factory()->for($this->zone)->create(['name' => 'Tanzania', 'position' => 1]);

        $this->actingAs($this->owner)->get(route('zones.show', $this->zone))->assertOk()
            ->assertSee('data-workbook', false)->assertSee('"name":"Schools"', false)->assertSee('"name":"Tanzania"', false)
            ->assertSee('"active":"'.$this->s.'"', false)->assertSee(json_encode(route('zones.changes', $this->zone)), false);
    }

    public function test_old_batches_are_pruned(): void
    {
        $this->save([$this->set('pupils01', 950, 900)]);
        ZoneChange::query()->update(['created_at' => now()->subDays(ZoneChange::KEEP_DAYS + 1)]);

        $this->artisan('model:prune', ['--model' => [ZoneChange::class]])->assertSuccessful();

        $this->assertSame(0, ZoneChange::query()->count());
    }
}
