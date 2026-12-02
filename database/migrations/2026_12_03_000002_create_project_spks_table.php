<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('project_spks')) {
            Schema::create('project_spks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->string('judul_spk', 150); // mis. SPK Pertama, SPK Amandemen 1
                $table->string('nomor_spk', 180)->nullable();
                $table->text('keterangan')->nullable(); // Keterangan amandemen / catatan
                $table->string('file_path', 255)->nullable();
                $table->string('original_name', 255)->nullable();
                $table->unsignedSmallInteger('urutan')->default(0);
                $table->timestamps();

                $table->foreign('project_id', 'fk_project_spks_project')
                    ->references('id')->on('projects')->onDelete('cascade');
                $table->index(['project_id', 'urutan'], 'idx_project_spks_order');
            });

            // Backfill SPK tunggal yang sudah ada pada tabel projects
            if (Schema::hasTable('projects')) {
                $existing = DB::table('projects')
                    ->where(function ($q) {
                        $q->whereNotNull('nomor_spk')->where('nomor_spk', '!=', '')
                          ->orWhereNotNull('spk_file_path');
                    })
                    ->get(['id', 'nomor_spk', 'spk_file_path', 'spk_original_name']);

                $now = now();
                foreach ($existing as $proj) {
                    DB::table('project_spks')->insert([
                        'project_id'    => $proj->id,
                        'judul_spk'     => 'SPK Pertama',
                        'nomor_spk'     => $proj->nomor_spk,
                        'keterangan'    => null,
                        'file_path'     => $proj->spk_file_path,
                        'original_name' => $proj->spk_original_name,
                        'urutan'        => 0,
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_spks');
    }
};
