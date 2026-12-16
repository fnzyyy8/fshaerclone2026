<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operator who installed the SR, filled in on the SR material form (required on web,
 * optional through the mobile API until the app has the field). Printable on a BA
 * template as {{sr_data.nama_operator}}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sr_data', function (Blueprint $table) {
            $table->string('nama_operator', 100)->nullable()->after('merk_brand_mgrt');
        });
    }

    public function down(): void
    {
        Schema::table('sr_data', function (Blueprint $table) {
            $table->dropColumn('nama_operator');
        });
    }
};
