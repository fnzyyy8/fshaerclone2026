<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the "customer_inputer" role: a user who may only view and add
     * calon pelanggan (customer data entry).
     *
     * user_roles.role is a MySQL ENUM, so the new value has to be added to
     * the column definition. Other drivers (e.g. SQLite in CI) store it as
     * plain text and need no change.
     */
    private const ROLES_BEFORE = ['super_admin', 'admin', 'sk', 'sr', 'mgrt', 'gas_in', 'cgp', 'tracer', 'jalur'];

    public function up(): void
    {
        if (! Schema::hasTable('user_roles') || DB::getDriverName() !== 'mysql') {
            return;
        }

        $this->setEnum([...self::ROLES_BEFORE, 'customer_inputer']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_roles') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::table('user_roles')->where('role', 'customer_inputer')->delete();
        $this->setEnum(self::ROLES_BEFORE);
    }

    private function setEnum(array $roles): void
    {
        $values = implode(',', array_map(fn ($role) => DB::getPdo()->quote($role), $roles));
        DB::statement("ALTER TABLE `user_roles` MODIFY `role` ENUM({$values}) NOT NULL");
    }
};
