<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('location_options')) {
            Schema::create('location_options', function (Blueprint $table) {
                $table->id();
                $table->string('type', 30)->index(); // provinsi, kota_kabupaten, kecamatan, kelurahan
                $table->string('name', 120);
                $table->timestamps();

                $table->unique(['type', 'name']);
            });
        }

        // Seed initial options from defaults and existing calon_pelanggan data
        $now = now();
        $seedRows = [
            ['type' => 'provinsi', 'name' => 'D.I. YOGYAKARTA'],
            ['type' => 'kota_kabupaten', 'name' => 'SLEMAN'],
            ['type' => 'kecamatan', 'name' => 'DEPOK'],
        ];

        if (Schema::hasTable('calon_pelanggan')) {
            foreach (['provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan'] as $col) {
                if (! Schema::hasColumn('calon_pelanggan', $col)) {
                    continue;
                }
                $values = DB::table('calon_pelanggan')
                    ->whereNotNull($col)
                    ->where($col, '!=', '')
                    ->distinct()
                    ->pluck($col);

                foreach ($values as $val) {
                    $trimmed = trim((string) $val);
                    if ($trimmed !== '') {
                        $seedRows[] = ['type' => $col, 'name' => $trimmed];
                    }
                }
            }
        }

        foreach ($seedRows as $row) {
            DB::table('location_options')->insertOrIgnore([
                'type' => $row['type'],
                'name' => $row['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('location_options');
    }
};
