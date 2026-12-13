<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class SuperAdminSeeder extends Seeder
{
    /**
     * Creates or updates the platform super admin from SUPER_ADMIN_EMAIL /
     * SUPER_ADMIN_PASSWORD. Skips silently when no password is configured,
     * which is the normal case outside the owner's deployment.
     */
    public function run(): void
    {
        $password = AdminSeeder::clean(env('SUPER_ADMIN_PASSWORD'));
        if ($password === '') {
            return;
        }

        $email = strtolower(AdminSeeder::clean(env('SUPER_ADMIN_EMAIL') ?: 'super@dxn.local'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        User::unguarded(fn () => User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Super Admin',
                'role' => 'super_admin',
                'password' => $password,
                'tenant_id' => null,
                'is_active' => true,
            ],
        ));
    }
}
