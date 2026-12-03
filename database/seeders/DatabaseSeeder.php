<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        $this->command->info('🚀 Starting JARS Database Seeding...');

        $this->call([
            UserSeeder::class,
            // CalonPelangganSeeder::class,
            // SkDataSeeder::class,
            // SrDataSeeder::class,
            // MgrtDataSeeder::class,
            // GasInDataSeeder::class,
            // PhotoApprovalSeeder::class,
            // FileStorageSeeder::class,
            // NotificationSeeder::class,
            // AuditLogSeeder::class,
        ]);

        $this->command->info('✅ JARS Database Seeding completed successfully!');

        $this->command->info('Demo users use the password from SEED_USER_PASSWORD in .env.');
    }
}
