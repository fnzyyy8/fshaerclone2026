<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gas meter readings on the Gas In form, all optional: start of the meter calibration
 * (month and year, "YYYY-MM"), the starting meter stand (m³), pressure (mbar) and
 * temperature (°C). Printable on a BA template as {{gas_in_data.kolom}}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gas_in_data', function (Blueprint $table) {
            $table->string('awal_kalibrasi', 7)->nullable()->after('tanggal_gas_in');
            $table->decimal('stand_meter_awal', 12, 3)->nullable()->after('awal_kalibrasi');
            $table->decimal('tekanan', 8, 2)->nullable()->after('stand_meter_awal');
            $table->decimal('suhu', 5, 2)->nullable()->after('tekanan');
        });
    }

    public function down(): void
    {
        Schema::table('gas_in_data', function (Blueprint $table) {
            $table->dropColumn(['awal_kalibrasi', 'stand_meter_awal', 'tekanan', 'suhu']);
        });
    }
};
