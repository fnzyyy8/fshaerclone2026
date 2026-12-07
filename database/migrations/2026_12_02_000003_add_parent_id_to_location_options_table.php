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
            return;
        }

        if (! Schema::hasColumn('location_options', 'parent_id')) {
            Schema::table('location_options', function (Blueprint $table) {
                $table->unsignedBigInteger('parent_id')->nullable()->after('type')->index();
            });

            // Replace unique(type, name) with unique(type, parent_id, name)
            try {
                Schema::table('location_options', function (Blueprint $table) {
                    $table->dropUnique('location_options_type_name_unique');
                });
            } catch (Throwable $e) {
                // Index may already be dropped or named differently
            }

            Schema::table('location_options', function (Blueprint $table) {
                $table->unique(['type', 'parent_id', 'name'], 'location_options_type_parent_name_unique');
                $table->foreign('parent_id', 'location_options_parent_id_foreign')
                    ->references('id')
                    ->on('location_options')
                    ->restrictOnDelete();
            });
        }

        // Link existing known options into hierarchy
        $findId = function (string $type, string $name): ?int {
            $id = DB::table('location_options')
                ->where('type', $type)
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])
                ->value('id');

            return $id ? (int) $id : null;
        };

        // 1. Link defaults from app_settings if present
        $defProv = DB::table('app_settings')->where('key', 'default_provinsi')->value('value');
        $defKota = DB::table('app_settings')->where('key', 'default_kota_kabupaten')->value('value');
        $defKec = DB::table('app_settings')->where('key', 'default_kecamatan')->value('value');

        if ($defProv && $defKota) {
            $provId = $findId('provinsi', $defProv);
            $kotaId = $findId('kota_kabupaten', $defKota);
            if ($provId && $kotaId) {
                DB::table('location_options')->where('id', $kotaId)->whereNull('parent_id')->update(['parent_id' => $provId]);
                if ($defKec) {
                    $kecId = $findId('kecamatan', $defKec);
                    if ($kecId) {
                        DB::table('location_options')->where('id', $kecId)->whereNull('parent_id')->update(['parent_id' => $kotaId]);
                    }
                }
            }
        }

        // 2. Link D.I. YOGYAKARTA -> SLEMAN -> DEPOK if present
        $diyId = $findId('provinsi', 'D.I. YOGYAKARTA');
        $slemanId = $findId('kota_kabupaten', 'SLEMAN');
        $depokId = $findId('kecamatan', 'DEPOK');
        if ($diyId && $slemanId) {
            DB::table('location_options')->where('id', $slemanId)->whereNull('parent_id')->update(['parent_id' => $diyId]);
        }
        if ($slemanId && $depokId) {
            DB::table('location_options')->where('id', $depokId)->whereNull('parent_id')->update(['parent_id' => $slemanId]);
        }

        // 3. Link any existing calon_pelanggan combinations
        if (Schema::hasTable('calon_pelanggan') && Schema::hasColumn('calon_pelanggan', 'provinsi')) {
            $combos = DB::table('calon_pelanggan')
                ->select('provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan')
                ->distinct()
                ->get();

            $now = now();
            foreach ($combos as $c) {
                $pId = null;
                if (! empty(trim((string) $c->provinsi))) {
                    $pName = trim((string) $c->provinsi);
                    $pId = $findId('provinsi', $pName);
                    if (! $pId) {
                        $pId = DB::table('location_options')->insertGetId([
                            'type' => 'provinsi', 'parent_id' => null, 'name' => $pName, 'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                }
                $kId = null;
                if ($pId && ! empty(trim((string) $c->kota_kabupaten))) {
                    $kName = trim((string) $c->kota_kabupaten);
                    $kId = DB::table('location_options')->where('type', 'kota_kabupaten')->where('parent_id', $pId)->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($kName)])->value('id');
                    if (! $kId) {
                        $orphan = DB::table('location_options')->where('type', 'kota_kabupaten')->whereNull('parent_id')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($kName)])->value('id');
                        if ($orphan) {
                            DB::table('location_options')->where('id', $orphan)->update(['parent_id' => $pId]);
                            $kId = $orphan;
                        } else {
                            $kId = DB::table('location_options')->insertGetId([
                                'type' => 'kota_kabupaten', 'parent_id' => $pId, 'name' => $kName, 'created_at' => $now, 'updated_at' => $now,
                            ]);
                        }
                    }
                }
                $kecId = null;
                if ($kId && ! empty(trim((string) $c->kecamatan))) {
                    $kecName = trim((string) $c->kecamatan);
                    $kecId = DB::table('location_options')->where('type', 'kecamatan')->where('parent_id', $kId)->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($kecName)])->value('id');
                    if (! $kecId) {
                        $orphan = DB::table('location_options')->where('type', 'kecamatan')->whereNull('parent_id')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($kecName)])->value('id');
                        if ($orphan) {
                            DB::table('location_options')->where('id', $orphan)->update(['parent_id' => $kId]);
                            $kecId = $orphan;
                        } else {
                            $kecId = DB::table('location_options')->insertGetId([
                                'type' => 'kecamatan', 'parent_id' => $kId, 'name' => $kecName, 'created_at' => $now, 'updated_at' => $now,
                            ]);
                        }
                    }
                }
                if ($kecId && ! empty(trim((string) $c->kelurahan))) {
                    $kelName = trim((string) $c->kelurahan);
                    $exists = DB::table('location_options')->where('type', 'kelurahan')->where('parent_id', $kecId)->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($kelName)])->exists();
                    if (! $exists) {
                        $orphan = DB::table('location_options')->where('type', 'kelurahan')->whereNull('parent_id')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($kelName)])->value('id');
                        if ($orphan) {
                            DB::table('location_options')->where('id', $orphan)->update(['parent_id' => $kecId]);
                        } else {
                            DB::table('location_options')->insert([
                                'type' => 'kelurahan', 'parent_id' => $kecId, 'name' => $kelName, 'created_at' => $now, 'updated_at' => $now,
                            ]);
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('location_options') && Schema::hasColumn('location_options', 'parent_id')) {
            Schema::table('location_options', function (Blueprint $table) {
                $table->dropForeign('location_options_parent_id_foreign');
                $table->dropUnique('location_options_type_parent_name_unique');
                $table->dropColumn('parent_id');
                $table->unique(['type', 'name'], 'location_options_type_name_unique');
            });
        }
    }
};
