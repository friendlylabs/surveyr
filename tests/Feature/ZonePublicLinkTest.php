<?php

namespace Tests\Feature;

use App\Models\Zone;
use App\Models\ZoneSheet;
use App\Support\Zones\ZoneFeed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ZonePublicLinkTest
 *
 * A zone's public link (Public\ZonesController, ZoneQuery, ZoneFeed), which published forms and the mobile app call
 * with legacy's url and parameters and read in legacy's format: the map of sheets, a sheet's rows, search, sorting,
 * paging, distinct values, the csv / summary / meta formats, legacy codes, the published file, caching and CORS.
 */
class ZonePublicLinkTest extends TestCase
{
    use RefreshDatabase;

    private Zone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ZoneFeed::DISK);

        // shaped like legacy's live "Schools" zone: two sheets, a header with a trailing space
        $this->zone = Zone::factory()->legacy(2)->create(['name' => 'Schools']);
        ZoneSheet::factory()->for($this->zone)->columns(['Name', 'Region'])->withRows([
            ['Name' => 'Moi Primary', 'Region' => 'Nairobi'],
        ])->create(['name' => 'Kenya', 'position' => 0]);
        ZoneSheet::factory()->for($this->zone)->columns(['Name', 'Region', 'District ', 'Pupils' => 'number'])->withRows([
            ['Name' => 'Bwiru Girls', 'Region' => 'Mwanza', 'District ' => 'Ilemela', 'Pupils' => 900],
            ['Name' => 'Arusha Secondary', 'Region' => 'Arusha', 'Pupils' => 120],
            [],
            ['Name' => 'Azania', 'Region' => 'Dar es Salaam', 'District ' => 'Ilala', 'Pupils' => 1500.0],
        ])->create(['name' => 'Tanzania', 'position' => 1]);
    }

    /** The zone's link with these query parameters. */
    private function link(array $query = [], ?string $code = null): string
    {
        return route('zones.public', ['code' => $code ?? $this->zone->hash] + $query);
    }

    public function test_the_link_serves_every_sheet_as_text_by_column_name(): void
    {
        $this->getJson($this->link())->assertOk()->assertExactJson([
            'Kenya' => [['Name' => 'Moi Primary', 'Region' => 'Nairobi']],
            'Tanzania' => [
                ['Name' => 'Bwiru Girls', 'Region' => 'Mwanza', 'District ' => 'Ilemela', 'Pupils' => '900'],
                ['Name' => 'Arusha Secondary', 'Region' => 'Arusha', 'District ' => null, 'Pupils' => '120'],
                ['Name' => 'Azania', 'Region' => 'Dar es Salaam', 'District ' => 'Ilala', 'Pupils' => '1500'],
            ],
        ]);
    }

    public function test_a_sheet_comes_as_a_bare_list_of_rows(): void
    {
        $this->getJson($this->link(['sheet' => 'Kenya']))->assertOk()
            ->assertExactJson([['Name' => 'Moi Primary', 'Region' => 'Nairobi']]);
        $this->getJson($this->link(['sheet' => 'Uganda']))->assertNotFound()->assertHeaderMissing('ETag')
            ->assertExactJson(['status' => false, 'message' => "Sheet 'Uganda' not found"]);
    }

    public function test_legacy_codes_and_the_old_address_reach_the_zone(): void
    {
        $this->getJson($this->link(['sheet' => 'Kenya'], md5('2')))->assertOk()->assertJsonCount(1);
        $this->get('/p/zones/show/'.md5('2').'?sheet=Kenya')->assertRedirect($this->link(['sheet' => 'Kenya'], md5('2')));
    }

    public function test_unknown_and_private_zones_are_not_found(): void
    {
        $this->getJson($this->link([], str_repeat('a', 20)))->assertNotFound()->assertExactJson(['status' => false, 'message' => 'Zone not found']);
        $this->getJson($this->link([], 'not-a-code'))->assertNotFound();

        $this->zone->update(['is_public' => false]);
        $this->getJson($this->link())->assertNotFound();
    }

    public function test_search_matches_a_column_or_any_value_ignoring_case(): void
    {
        $this->getJson($this->link(['sheet' => 'Tanzania', 'search' => 'arusha', 'column' => 'Region']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.Name', 'Arusha Secondary');
        // without a column, any value; sheets without a match are dropped
        $this->getJson($this->link(['search' => 'ILALA']))->assertOk()
            ->assertJsonMissingPath('Kenya')->assertJsonCount(1, 'Tanzania');
    }

    public function test_rows_sort_as_numbers_or_text_and_page(): void
    {
        $this->getJson($this->link(['sheet' => 'Tanzania', 'sort_by' => 'Pupils', 'sort_order' => 'desc']))
            ->assertJsonPath('0.Name', 'Azania')->assertJsonPath('2.Name', 'Arusha Secondary');
        $this->getJson($this->link(['sheet' => 'Tanzania', 'sort_by' => 'Name', 'limit' => 1, 'offset' => 1]))
            ->assertExactJson([['Name' => 'Azania', 'Region' => 'Dar es Salaam', 'District ' => 'Ilala', 'Pupils' => '1500']]);
    }

    public function test_distinct_values_for_one_sheet_and_for_several(): void
    {
        $this->getJson($this->link(['sheet' => 'Kenya', 'distinct' => 'Region']))
            ->assertExactJson(['column' => 'Region', 'values' => ['Nairobi'], 'count' => 1, 'sheet' => 'Kenya']);
        $this->getJson($this->link(['distinct' => 'Region']))
            ->assertJsonPath('sheets.Tanzania', ['Mwanza', 'Arusha', 'Dar es Salaam'])
            ->assertJsonPath('total_count', 4);
    }

    public function test_summary_and_meta_formats(): void
    {
        // the mobile app reads the zone's name from the summary
        $this->getJson($this->link(['format' => 'summary']))->assertExactJson([
            'name' => 'Schools',
            'total_sheets' => 2,
            'sheets' => [
                'Kenya' => ['row_count' => 1, 'column_count' => 2, 'columns' => ['Name', 'Region']],
                'Tanzania' => ['row_count' => 3, 'column_count' => 4, 'columns' => ['Name', 'Region', 'District ', 'Pupils']],
            ],
        ]);
        $this->getJson($this->link(['format' => 'meta', 'sheet' => 'Kenya']))
            ->assertJsonPath('meta', ['available_sheets' => ['Kenya', 'Tanzania'], 'total_sheets' => 2, 'requested_sheet' => 'Kenya'])
            ->assertJsonPath('data.Kenya.0.Name', 'Moi Primary');
    }

    public function test_csv_format(): void
    {
        $response = $this->get($this->link(['format' => 'csv', 'sheet' => 'Kenya']))->assertOk();

        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="Kenya_', $response->headers->get('Content-Disposition'));
        $this->assertSame("\xEF\xBB\xBF\"Name\",\"Region\"\n\"Moi Primary\",\"Nairobi\"\n\n", $response->getContent());
    }

    public function test_hidden_columns_stay_off_the_link(): void
    {
        $sheet = $this->zone->sheets()->where('name', 'Kenya')->first();
        $sheet->update(['columns' => array_map(fn ($column) => ['public' => $column['name'] !== 'Region'] + $column, $sheet->columns)]);
        $this->zone->touchVersion();

        $this->getJson($this->link(['sheet' => 'Kenya']))->assertExactJson([['Name' => 'Moi Primary']]);
    }

    public function test_a_column_left_unnamed_in_row_1_is_named_by_its_index_as_legacy_did(): void
    {
        $sheet = $this->zone->sheets()->where('name', 'Kenya')->first();
        $sheet->update(['columns' => array_map(fn ($column) => ['name' => $column['name'] === 'Region' ? '' : $column['name']] + $column, $sheet->columns)]);
        $this->zone->touchVersion();

        $this->getJson($this->link(['sheet' => 'Kenya']))->assertExactJson([['Name' => 'Moi Primary', 'Column 1' => 'Nairobi']]);
    }

    public function test_the_feed_is_published_as_a_file_and_rebuilt_when_the_zone_changes(): void
    {
        $this->getJson($this->link())->assertOk();
        $path = "zones/{$this->zone->hash}.json";
        Storage::disk(ZoneFeed::DISK)->assertExists($path);
        $this->assertSame($this->zone->version, json_decode(Storage::disk(ZoneFeed::DISK)->get($path), true)['version']);

        // served from the file while the version matches
        Storage::disk(ZoneFeed::DISK)->put($path, json_encode(['version' => $this->zone->version, 'data' => ['From file' => []]]));
        $this->getJson($this->link())->assertExactJson(['From file' => []]);

        // a newer zone rebuilds it from the database
        $this->zone->touchVersion();
        $this->getJson($this->link())->assertJsonCount(2);
    }

    public function test_unchanged_data_answers_not_modified(): void
    {
        $etag = $this->getJson($this->link(['sheet' => 'Kenya']))->assertOk()
            ->assertHeader('Cache-Control', 'max-age=60, public')->headers->get('ETag');

        $this->getJson($this->link(['sheet' => 'Kenya']), ['If-None-Match' => $etag])->assertStatus(304);
        $this->zone->touchVersion();
        $this->getJson($this->link(['sheet' => 'Kenya']), ['If-None-Match' => $etag])->assertOk();
    }

    public function test_the_mobile_app_may_call_it_from_another_origin_without_a_session(): void
    {
        $response = $this->getJson($this->link(), ['Origin' => 'capacitor://localhost', 'Authorization' => 'Bearer legacy-token'])
            ->assertOk()->assertHeader('Access-Control-Allow-Origin', '*');

        $this->assertEmpty($response->headers->getCookies());
    }

    public function test_the_link_is_rate_limited(): void
    {
        for ($i = 0; $i < 300; $i++) {
            $this->getJson($this->link(['sheet' => 'Kenya']))->assertOk();
        }
        $this->getJson($this->link(['sheet' => 'Kenya']))->assertStatus(429);
    }
}
