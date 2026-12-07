<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isometric_drawings')) {
            Schema::create('isometric_drawings', function (Blueprint $table) {
                $table->id();
                $table->string('reff_id_pelanggan', 50);
                $table->string('module_name', 20); // sk | sr
                $table->string('drawing_number', 80)->nullable();
                $table->string('revision', 10)->default('0');
                $table->string('design_code', 80)->default('ASME B31.3');
                $table->unsignedSmallInteger('north_angle')->default(0); // 0, 90, 180, 270
                $table->json('drawing_json')->nullable(); // nodes, segments, fittings, labels
                $table->longText('svg_markup')->nullable(); // rendered clean SVG for PDF
                $table->json('bom_json')->nullable(); // ASME B31.3 BOM rows
                $table->json('spec_overrides_json')->nullable(); // optional per-drawing spec overrides
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->foreign('reff_id_pelanggan', 'fk_iso_draw_reff')
                    ->references('reff_id_pelanggan')->on('calon_pelanggan')->onDelete('cascade');
                $table->foreign('created_by', 'fk_iso_draw_created_by')
                    ->references('id')->on('users')->nullOnDelete();
                $table->foreign('updated_by', 'fk_iso_draw_updated_by')
                    ->references('id')->on('users')->nullOnDelete();

                $table->unique(['reff_id_pelanggan', 'module_name'], 'uq_iso_draw_customer_module');
                $table->index('module_name', 'idx_iso_draw_module');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('isometric_drawings');
    }
};
