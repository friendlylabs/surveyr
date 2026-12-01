<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DatabaseSeederTest
 *
 * `php artisan db:seed` on a fresh install: the roles and the admin come in with their public hashes (HasHash), which a
 * bulk insert would skip.
 */
class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_a_fresh_install_gives_every_record_its_hash(): void
    {
        $this->seed();

        $this->assertSame(2, Role::count());
        $this->assertSame(0, Role::whereNull('hash')->count());
        $this->assertNotNull(User::where('email', 'admin@admin.com')->value('hash'));
    }
}
