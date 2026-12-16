<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Source of a customer's SK / SR isometric: aplikasi (web editor), gambar (uploaded image) or
 * scan (photo / scan of the paper sheet). Null = before the choice existed (and the mobile app).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sk_data', 'sr_data'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('isometric_source', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['sk_data', 'sr_data'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('isometric_source');
            });
        }
    }
};
