<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storage a project uses, measured by `php artisan projects:measure-storage`
 * (nightly, or from the "Hitung ulang" button of the Projects page).
 * One row per project; user accounts and their data are not counted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_storage_usages', function (Blueprint $table) {
            $table->foreignId('project_id')->primary()->constrained()->cascadeOnDelete();
            // Photos, signatures and SPK files on disk.
            $table->unsignedBigInteger('file_bytes')->default(0);
            $table->unsignedInteger('file_count')->default(0);
            // Estimate: the project's rows x the average row size of each table.
            $table->unsignedBigInteger('db_bytes')->default(0);
            $table->unsignedBigInteger('total_bytes')->default(0)->index();
            // {"Foto SK": 123, "Database": 456, ...} for the tooltip on the Projects page.
            $table->json('breakdown')->nullable();
            $table->timestamp('measured_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_storage_usages');
    }
};
