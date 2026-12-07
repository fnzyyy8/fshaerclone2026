<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional number of stove burners (jumlah tungku) for the SK, printed in
     * the "Kebutuhan konversi peralatan Gas" table of the Berita Acara SK.
     */
    public function up(): void
    {
        if (Schema::hasTable('sk_data') && ! Schema::hasColumn('sk_data', 'jumlah_tungku')) {
            Schema::table('sk_data', function (Blueprint $table) {
                $table->unsignedTinyInteger('jumlah_tungku')->nullable()->after('qty_tee_1_2');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sk_data') && Schema::hasColumn('sk_data', 'jumlah_tungku')) {
            Schema::table('sk_data', function (Blueprint $table) {
                $table->dropColumn('jumlah_tungku');
            });
        }
    }
};
