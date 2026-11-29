<?php

namespace Tests\Feature;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\Zone;
use App\Models\ZoneSheet;
use App\Support\Zones\ZoneFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ZonesTest
 *
 * Zones in the app (ZonesController, ZonePolicy): the list, starting one with an empty first sheet, reading its
 * sheets, its settings and public link, deleting it, and who may do which.
 */
class ZonesTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $workspace;

    private User $owner;

    private Zone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(ZoneFeed::DISK);
        $this->workspace = Workspace::factory()->create();
        $this->owner = $this->member();
        $this->zone = Zone::factory()->in($this->workspace)->by($this->owner)->create(['name' => 'Countries']);
        ZoneSheet::factory()->for($this->zone)->withRows([['code' => 'KE', 'name' => 'Kenya']])->create();
    }

    /** A workspace member with the given workspace role. */
    private function member(WorkspaceRole $role = WorkspaceRole::Member): User
    {
        $user = User::factory()->create();
        $this->workspace->addMember($user, $role);
        $user->switchWorkspace($this->workspace);

        return $user;
    }

    public function test_members_see_the_workspace_zones_only(): void
    {
        Zone::factory()->create(['name' => 'Elsewhere']);

        $this->actingAs($this->member())->get(route('zones'))->assertOk()
            ->assertSee('Countries')->assertSee('1 row')->assertDontSee('Elsewhere');
    }

    public function test_a_member_starts_a_zone_with_an_empty_first_sheet(): void
    {
        $member = $this->member();

        $this->actingAs($member)->postJson(route('zones.store'), ['name' => '  Schools ', 'description' => ''])->assertOk();

        $zone = Zone::query()->where('name', 'Schools')->firstOrFail();
        $this->assertSame($member->id, $zone->user_id);
        $this->assertSame($this->workspace->id, $zone->workspace_id);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{20}$/', $zone->hash);
        $this->assertSame([ZoneSheet::DEFAULT_NAME], $zone->sheets()->pluck('name')->all());
        $this->assertSame([], $zone->sheets()->first()->columns);

        $this->actingAs($member)->postJson(route('zones.store'), ['name' => ''])->assertUnprocessable();
    }

    public function test_the_zone_shows_its_sheets_and_rows(): void
    {
        $this->actingAs($this->member())->get(route('zones.show', $this->zone))->assertOk()
            ->assertSee(ZoneSheet::DEFAULT_NAME)->assertSee('Kenya')->assertSee('id="exportMenu"', false)
            ->assertDontSee('id="updateZone"', false)->assertDontSee('data-pc-target="#updateZone"', false);

        // editors get the Edit button (the zone's settings, with its public link)
        $this->actingAs($this->owner)->get(route('zones.show', $this->zone))->assertOk()
            ->assertSee('id="updateZone"', false)->assertSee('data-pc-target="#updateZone"', false);
    }

    public function test_zones_of_another_workspace_are_not_found(): void
    {
        $other = Zone::factory()->create();

        $this->actingAs($this->owner)->get(route('zones.show', $other))->assertNotFound();
    }

    public function test_editors_rename_but_only_the_owner_and_managers_switch_the_link(): void
    {
        $editor = $this->member();
        $this->zone->editors()->attach($editor);

        $this->actingAs($editor)->postJson(route('zones.update', $this->zone), ['name' => 'Nations', 'has_public_link' => 1])->assertOk();
        $this->assertSame('Nations', $this->zone->fresh()->name);
        $this->assertTrue($this->zone->fresh()->is_public);
        $this->assertSame(2, $this->zone->fresh()->version);

        $this->actingAs($this->member())->postJson(route('zones.update', $this->zone), ['name' => 'Taken'])->assertForbidden();

        $this->actingAs($this->member(WorkspaceRole::Admin))->postJson(route('zones.update', $this->zone), ['name' => 'Nations', 'has_public_link' => 1])->assertOk();
        $this->assertFalse($this->zone->fresh()->is_public);
    }

    public function test_turning_the_link_off_removes_the_published_file(): void
    {
        ZoneFeed::publish($this->zone);
        Storage::disk(ZoneFeed::DISK)->assertExists("zones/{$this->zone->hash}.json");

        $this->actingAs($this->owner)->postJson(route('zones.update', $this->zone), ['name' => 'Countries', 'has_public_link' => 1])->assertOk();

        Storage::disk(ZoneFeed::DISK)->assertMissing("zones/{$this->zone->hash}.json");
        $this->getJson($this->zone->publicUrl())->assertNotFound();
    }

    public function test_the_zone_page_lets_editors_edit_and_import_and_others_read(): void
    {
        $this->actingAs($this->owner)->get(route('zones.show', $this->zone))->assertOk()
            ->assertSee('id="zoneColumn"', false)->assertSee('id="importSheet"', false)->assertSee('"readOnly":false', false);
        $this->actingAs($this->member())->get(route('zones.show', $this->zone))->assertOk()
            ->assertDontSee('id="zoneColumn"', false)->assertDontSee('id="importSheet"', false)->assertSee('"readOnly":true', false);
    }

    public function test_the_owner_deletes_the_zone_with_its_sheets_rows_and_file(): void
    {
        ZoneFeed::publish($this->zone);

        $this->actingAs($this->member())->postJson(route('zones.destroy', $this->zone))->assertForbidden();
        $this->actingAs($this->owner)->postJson(route('zones.destroy', $this->zone))->assertOk()->assertJsonPath('redirect', route('zones'));

        $this->assertModelMissing($this->zone);
        $this->assertDatabaseCount('zone_sheets', 0);
        $this->assertDatabaseCount('zone_rows', 0);
        Storage::disk(ZoneFeed::DISK)->assertMissing("zones/{$this->zone->hash}.json");
    }
}
