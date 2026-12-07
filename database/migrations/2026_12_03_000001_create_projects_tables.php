<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('projects')) {
            Schema::create('projects', function (Blueprint $table) {
                $table->id();
                $table->string('nama_proyek', 180);
                $table->string('kode_proyek', 60)->unique();
                $table->string('nomor_spk', 180)->nullable();
                $table->string('spk_file_path', 255)->nullable();
                $table->string('spk_original_name', 255)->nullable();
                $table->date('tanggal_mulai')->nullable();
                $table->date('tanggal_selesai')->nullable();
                $table->boolean('has_padukuhan_detail')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('created_by', 'fk_projects_created_by')
                    ->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by', 'fk_projects_updated_by')
                    ->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('project_regions')) {
            Schema::create('project_regions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->string('provinsi', 120);
                $table->string('kota_kabupaten', 120);
                $table->string('kecamatan', 120);
                $table->string('kelurahan', 120);
                $table->string('padukuhan', 120)->nullable();
                $table->timestamps();

                $table->foreign('project_id', 'fk_project_regions_project')
                    ->references('id')->on('projects')->onDelete('cascade');

                $table->index(['project_id', 'provinsi', 'kota_kabupaten'], 'idx_proj_reg_prov_kota');
                $table->index(['project_id', 'kecamatan', 'kelurahan'], 'idx_proj_reg_kec_kel');
            });
        }

        if (! Schema::hasTable('project_user')) {
            Schema::create('project_user', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamps();

                $table->foreign('project_id', 'fk_project_user_project')
                    ->references('id')->on('projects')->onDelete('cascade');
                $table->foreign('user_id', 'fk_project_user_user')
                    ->references('id')->on('users')->onDelete('cascade');

                $table->unique(['project_id', 'user_id'], 'uq_project_user');
                $table->index('user_id', 'idx_project_user_user');
            });
        }

        // Add nullable project_id to calon_pelanggan (existing rows stay null until assigned by Super Admin)
        if (Schema::hasTable('calon_pelanggan') && ! Schema::hasColumn('calon_pelanggan', 'project_id')) {
            Schema::table('calon_pelanggan', function (Blueprint $table) {
                $table->unsignedBigInteger('project_id')->nullable()->after('reff_id_pelanggan');
                $table->foreign('project_id', 'fk_calon_pelanggan_project')
                    ->references('id')->on('projects')->nullOnDelete();
                $table->index('project_id', 'idx_calon_pelanggan_project');
            });
        }

        // Add nullable project_id to jalur_clusters
        if (Schema::hasTable('jalur_clusters') && ! Schema::hasColumn('jalur_clusters', 'project_id')) {
            Schema::table('jalur_clusters', function (Blueprint $table) {
                $table->unsignedBigInteger('project_id')->nullable()->after('id');
                $table->foreign('project_id', 'fk_jalur_clusters_project')
                    ->references('id')->on('projects')->nullOnDelete();
                $table->index('project_id', 'idx_jalur_clusters_project');
            });
        }

        // Add nullable project_id to hse_daily_reports
        if (Schema::hasTable('hse_daily_reports') && ! Schema::hasColumn('hse_daily_reports', 'project_id')) {
            Schema::table('hse_daily_reports', function (Blueprint $table) {
                $table->unsignedBigInteger('project_id')->nullable()->after('id');
                $table->foreign('project_id', 'fk_hse_daily_reports_project')
                    ->references('id')->on('projects')->nullOnDelete();
                $table->index('project_id', 'idx_hse_daily_reports_project');
            });
        }

        // Add nullable project_id to hse_data if table exists
        if (Schema::hasTable('hse_data') && ! Schema::hasColumn('hse_data', 'project_id')) {
            Schema::table('hse_data', function (Blueprint $table) {
                $table->unsignedBigInteger('project_id')->nullable()->after('id');
                $table->foreign('project_id', 'fk_hse_data_project')
                    ->references('id')->on('projects')->nullOnDelete();
                $table->index('project_id', 'idx_hse_data_project');
            });
        }
    }

    public function down(): void
    {
        foreach (['hse_data', 'hse_daily_reports', 'jalur_clusters', 'calon_pelanggan'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'project_id')) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    $t->dropForeign("fk_{$table}_project");
                    $t->dropIndex("idx_{$table}_project");
                    $t->dropColumn('project_id');
                });
            }
        }

        Schema::dropIfExists('project_user');
        Schema::dropIfExists('project_regions');
        Schema::dropIfExists('projects');
    }
};
