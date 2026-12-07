<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_settings')) {
            Schema::create('app_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('calon_pelanggan') && ! Schema::hasColumn('calon_pelanggan', 'provinsi')) {
            Schema::table('calon_pelanggan', function (Blueprint $table) {
                $table->string('provinsi', 100)->nullable()->after('kota_kabupaten');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('calon_pelanggan') && Schema::hasColumn('calon_pelanggan', 'provinsi')) {
            Schema::table('calon_pelanggan', function (Blueprint $table) {
                $table->dropColumn('provinsi');
            });
        }

        Schema::dropIfExists('app_settings');
    }
};
