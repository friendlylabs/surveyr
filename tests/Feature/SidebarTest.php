<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_get_the_app_menu_without_administration(): void
    {
        $this->actingAs(User::factory()->role('member')->create())->get(route('dashboard'))
            ->assertOk()
            ->assertSee('fa-solid fa-grid-2', false)
            ->assertSee('aria-current="page"', false)
            ->assertSeeInOrder(['Dashboard', 'Forms', 'Flags', 'Zones'])
            ->assertDontSee('Components')
            ->assertDontSee('Administration')
            ->assertDontSee(route('admin.users'));
    }

    public function test_admins_also_get_the_administration_items(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertSeeInOrder(['Dashboard', 'Administration', 'Users', 'Settings'])
            ->assertDontSee('Components');
    }

    public function test_every_page_can_sign_in_the_collect_app_and_the_menu_names_the_workspace(): void
    {
        $user = User::factory()->role('member')->create(['email' => 'jane@example.com']);

        $page = $this->actingAs($user)->get(route('forms'))->assertOk()
            ->assertSee('data-collect-connect="'.route('profile.devices.code').'"', false)
            ->assertSee('id="confirmPassword"', false)->assertSee('id="deviceCode"', false);
        // the account menu: the workspace under the name, not the email
        $page->assertSee($user->fresh()->currentWorkspace->name)->assertDontSee('jane@example.com');
    }

    public function test_an_item_without_a_route_opens_the_under_development_dialog(): void
    {
        $this->blade('<x-sidebar.item route="admin.not-built-yet" icon="gear" label="Soon" />')
            ->assertSee('onclick="underDevelopment(event)"', false);
    }

    public function test_admin_routes_are_admin_only(): void
    {
        Route::middleware(['web', 'auth', 'can:admin'])->name('admin.')->prefix('admin')
            ->get('/_test', fn () => 'ok')->name('test');

        $this->actingAs(User::factory()->admin()->create())->get('/admin/_test')->assertOk();
        $this->actingAs(User::factory()->role('member')->create())->get('/admin/_test')->assertForbidden();
    }
}
