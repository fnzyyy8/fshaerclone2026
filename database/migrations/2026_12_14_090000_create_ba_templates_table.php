<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Berita Acara templates per SPK: the client's Word file (.docx) with {{tabel.kolom}}
 * placeholders, converted once to PDF by Gotenberg. One template per SPK and BA type:
 * uploading again replaces it and deletes the old files.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ba_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_spk_id')->constrained('project_spks')->cascadeOnDelete();
            // A key of BaSignature::registry(), e.g. ba_sk.
            $table->string('ba_type', 30);
            // Under storage/app, like the SPK files.
            $table->string('docx_path');
            $table->string('pdf_path');
            $table->string('original_name');
            $table->unsignedInteger('size');
            $table->char('sha256', 64);
            // Placeholders found in the docx, e.g. ["calon_pelanggan.nama_pelanggan", "sk_data.tanggal_instalasi|hari"].
            $table->json('placeholders');
            // Positions of the placeholders on the PDF, for filling it offline later.
            $table->json('fields')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_spk_id', 'ba_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ba_templates');
    }
};
