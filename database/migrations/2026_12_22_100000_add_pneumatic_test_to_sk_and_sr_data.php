<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pneumatic test of an SK / SR (printed on the pneumatic photo stamps of the mobile app):
// test pressure (bar), holding time (minutes) and when the "start" photo was taken.
// Nullable: records from before the fields existed have none.
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sk_data', 'sr_data'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'tekanan_uji')) {
                    $table->decimal('tekanan_uji', 8, 2)->nullable();
                }
                if (! Schema::hasColumn($tableName, 'holding_time')) {
                    $table->unsignedSmallInteger('holding_time')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'pneumatic_start_at')) {
                    $table->dateTime('pneumatic_start_at')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['sk_data', 'sr_data'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['tekanan_uji', 'holding_time', 'pneumatic_start_at']);
            });
        }
    }
};
