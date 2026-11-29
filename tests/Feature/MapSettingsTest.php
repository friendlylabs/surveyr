<?php

namespace Tests\Feature;

use App\Models\Form;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Support\MapSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * MapSettingsTest
 *
 * Admin › Settings › Maps (Admin\SettingsController, MapSettings): admins pick the map every location question and
 * Visualize map uses (OpenStreetMap, CARTO, MapTiler, Esri or their own tile server, with a key where the provider needs
 * one) and where place search goes; each provider keeps its own details, and every page with a form carries the
 * result for its maps.
 */
class MapSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->admin()->create();
    }

    private function save(array $input): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(route('admin.settings.maps'), $input + ['map_search' => 'nominatim']);
    }

    public function test_only_admins_change_the_maps_and_openstreetmap_is_the_default(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('admin.settings.maps'), ['map_provider' => 'esri'])->assertForbidden();

        $this->actingAs($this->admin)->get(route('admin.settings'))->assertOk()->assertSee(__('Maps'))->assertSee('data-map-preview', false);
        $this->assertSame([
            'tiles' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'darkTiles' => null,
            'attribution' => MapSettings::OSM_CREDIT,
            'maxZoom' => 19,
            'search' => MapSettings::NOMINATIM,
        ], MapSettings::client());
    }

    public function test_a_keyed_provider_builds_its_address_with_the_key_and_keeps_it_when_switching_away(): void
    {
        $this->save(['map_provider' => 'carto', 'carto_style' => 'auto'])->assertJsonValidationErrors('carto_key');
        $this->save(['map_provider' => 'carto', 'carto_style' => 'sepia', 'carto_key' => 'abc123'])->assertJsonValidationErrors('carto_style');

        $this->save(['map_provider' => 'carto', 'carto_style' => 'auto', 'carto_key' => 'abc123'])->assertOk();
        Settings::forget();
        $client = MapSettings::client();
        $this->assertSame('https://{s}.basemaps.cartocdn.com/rastertiles/light_all/{z}/{x}/{y}{r}.png?key=abc123', $client['tiles']);
        $this->assertSame('https://{s}.basemaps.cartocdn.com/rastertiles/dark_all/{z}/{x}/{y}{r}.png?key=abc123', $client['darkTiles']);
        $this->assertStringContainsString('CARTO', $client['attribution']);
        // kept encrypted
        $this->assertStringNotContainsString('abc123', Setting::where('key', 'maps.carto')->first()->getRawOriginal('value'));

        // switching to Esri and back keeps CARTO's key
        $this->save(['map_provider' => 'esri', 'esri_style' => 'imagery'])->assertOk();
        Settings::forget();
        $this->assertStringContainsString('World_Imagery', MapSettings::client()['tiles']);
        $this->assertSame(['style' => 'auto', 'key' => 'abc123'], MapSettings::details('carto'));

        $this->save(['map_provider' => 'maptiler', 'maptiler_style' => 'hybrid', 'maptiler_key' => 'mt-key_1'])->assertOk();
        Settings::forget();
        $this->assertSame('https://api.maptiler.com/maps/hybrid/256/{z}/{x}/{y}.jpg?key=mt-key_1', MapSettings::client()['tiles']);
    }

    public function test_an_own_tile_server_needs_placeholders_and_https_outside_the_local_network(): void
    {
        $this->save(['map_provider' => 'custom', 'custom_url' => 'https://tiles.example.org/map.png'])->assertJsonValidationErrors('custom_url');
        $this->save(['map_provider' => 'custom', 'custom_url' => 'http://tiles.example.org/{z}/{x}/{y}.png'])->assertJsonValidationErrors('custom_url');
        $this->save(['map_provider' => 'custom', 'custom_url' => 'http://tiles.lan/{z}/{x}/{y}.png', 'custom_max_zoom' => 30])->assertJsonValidationErrors('custom_max_zoom');

        $this->save([
            'map_provider' => 'custom', 'custom_url' => 'http://192.168.1.20/tiles/{z}/{x}/{y}.png', 'custom_attribution' => '© County survey', 'custom_max_zoom' => 17,
        ])->assertOk();
        Settings::forget();
        $client = MapSettings::client();
        $this->assertSame(['http://192.168.1.20/tiles/{z}/{x}/{y}.png', '© County survey', 17], [$client['tiles'], $client['attribution'], $client['maxZoom']]);
    }

    public function test_place_search_can_go_to_an_own_server_or_be_turned_off(): void
    {
        $this->save(['map_provider' => 'openstreetmap', 'openstreetmap_style' => 'standard', 'map_search' => 'custom'])->assertJsonValidationErrors('map_search_url');

        $this->save(['map_provider' => 'openstreetmap', 'openstreetmap_style' => 'humanitarian', 'map_search' => 'custom', 'map_search_url' => 'https://search.example.org/search'])->assertOk();
        Settings::forget();
        $this->assertSame('https://search.example.org/search', MapSettings::client()['search']);
        $this->assertStringContainsString('openstreetmap.fr/hot', MapSettings::client()['tiles']);

        $this->save(['map_provider' => 'openstreetmap', 'openstreetmap_style' => 'standard', 'map_search' => 'off'])->assertOk();
        Settings::forget();
        $this->assertNull(MapSettings::client()['search']);
    }

    public function test_every_page_with_a_form_carries_the_maps(): void
    {
        Settings::put('maps.provider', 'esri');
        Settings::put('maps.esri', ['style' => 'streets']);
        Settings::put('maps.search', 'off');
        $form = Form::factory()->in(Workspace::factory()->create())->create();

        // a respondent, not signed in
        $page = $this->get(route('public.forms.show', $form))->assertOk();

        $page->assertSee('name="surveyr-maps"', false)->assertSee('World_Street_Map', false);
        $this->assertStringContainsString('&quot;search&quot;:null', $page->getContent());
    }
}
