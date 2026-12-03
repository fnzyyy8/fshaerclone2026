<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Creates (or resets) a superadmin account for local development.
 *
 * Runs only when APP_ENV=local, so it can never create this account
 * on staging or production. Credentials come from LOCAL_SUPERADMIN_*
 * environment variables (set in docker-compose.yml).
 */
class LocalSuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('LocalSuperAdminSeeder skipped: APP_ENV is not local.');

            return;
        }

        $username = env('LOCAL_SUPERADMIN_USERNAME', 'superadmin');
        $email = env('LOCAL_SUPERADMIN_EMAIL', 'superadmin@jars.local');
        $password = env('LOCAL_SUPERADMIN_PASSWORD');

        if (! $password) {
            $this->command?->warn('LocalSuperAdminSeeder skipped: LOCAL_SUPERADMIN_PASSWORD is not set.');

            return;
        }

        $user = User::updateOrCreate(
            ['username' => $username],
            [
                'email' => $email,
                'password' => Hash::make($password),
                'name' => 'Super Administrator',
                'full_name' => 'Super Administrator',
                'is_active' => true,
            ]
        );

        $user->assignRole('super_admin');

        $this->command?->info("Local superadmin ready: username '{$username}'.");
    }
}
