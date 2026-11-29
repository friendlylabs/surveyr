<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\Support\Registration;
use App\Support\Workspaces;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * UserSeeder
 *
 * The roles (admin, and config/auth.php registration.default_role) and one admin to sign in with
 * (admin@admin.com / password).
 */
class UserSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        Role::insert([
            [
                'name' => 'admin',
                'description' => 'Full access, including user management',
            ],
            [
                'name' => Registration::defaultRole(),
                'description' => 'Signs in and uses the app; the role self-registered accounts get',
            ],
        ]);

        // the admin owns the workspace (with one workspace, the one everyone joins)
        Workspaces::provision(User::factory()->admin()->create([
            'name' => 'Admin User',
            'email' => 'admin@admin.com',
        ]));
    }
}
