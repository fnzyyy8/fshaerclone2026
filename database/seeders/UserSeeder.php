<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Seeds generic demo accounts for development and testing.
 *
 * No real people, personal emails or real passwords belong here: this file
 * is committed to git. All accounts share one password taken from
 * SEED_USER_PASSWORD in .env; when it is empty a random password is
 * generated and printed once. Existing users are never modified.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        $plainPassword = env('SEED_USER_PASSWORD') ?: Str::password(16, symbols: false);
        $password = Hash::make($plainPassword);

        $users = [
            ['username' => 'superadmin', 'email' => 'superadmin@jars.local', 'name' => 'Super Administrator', 'full_name' => 'Super Administrator', 'roles' => ['super_admin']],
            ['username' => 'admin', 'email' => 'admin@jars.local', 'name' => 'Admin CGP', 'full_name' => 'Administrator CGP Reviewer', 'roles' => ['admin']],
            ['username' => 'tracer001', 'email' => 'tracer001@jars.local', 'name' => 'Tracer Field', 'full_name' => 'Tracer Field Inspector', 'roles' => ['tracer']],

            // SK
            ['username' => 'sk001', 'email' => 'sk001@jars.local', 'name' => 'Petugas SK 1', 'full_name' => 'Petugas Sambungan Kompor 1', 'roles' => ['sk']],
            ['username' => 'sk002', 'email' => 'sk002@jars.local', 'name' => 'Petugas SK 2', 'full_name' => 'Petugas Sambungan Kompor 2', 'roles' => ['sk']],

            // SR
            ['username' => 'sr001', 'email' => 'sr001@jars.local', 'name' => 'Petugas SR 1', 'full_name' => 'Petugas Sambungan Rumah 1', 'roles' => ['sr']],
            ['username' => 'sr002', 'email' => 'sr002@jars.local', 'name' => 'Petugas SR 2', 'full_name' => 'Petugas Sambungan Rumah 2', 'roles' => ['sr']],

            // MGRT
            ['username' => 'mgrt001', 'email' => 'mgrt001@jars.local', 'name' => 'Petugas MGRT 1', 'full_name' => 'Petugas MGRT dan Pondasi 1', 'roles' => ['mgrt']],

            // Gas In
            ['username' => 'gasin001', 'email' => 'gasin001@jars.local', 'name' => 'Petugas Gas In 1', 'full_name' => 'Petugas Gas In 1', 'roles' => ['gas_in']],

            // CGP
            ['username' => 'cgp001', 'email' => 'cgp001@jars.local', 'name' => 'CGP Pipa 1', 'full_name' => 'CGP Jalur Pipa dan Penyambungan 1', 'roles' => ['cgp']],

            // Customer Inputer (hanya lihat + tambah calon pelanggan)
            ['username' => 'inputer001', 'email' => 'inputer001@jars.local', 'name' => 'Inputer 1', 'full_name' => 'Customer Inputer 1', 'roles' => ['customer_inputer']],
        ];

        foreach ($users as $userData) {
            $roles = $userData['roles'];
            unset($userData['roles']);

            $user = User::firstOrCreate(
                ['username' => $userData['username']],
                $userData + ['password' => $password, 'is_active' => true]
            );

            foreach ($roles as $role) {
                $user->assignRole($role);
            }

            $this->command->info("User ready: {$user->username} (".implode(', ', $roles).')');
        }

        $this->command->info('Seeded '.count($users).' demo users. Existing users were left unchanged.');

        if (! env('SEED_USER_PASSWORD')) {
            $this->command->warn("SEED_USER_PASSWORD is empty; new users got this generated password: {$plainPassword}");
        }
    }
}
