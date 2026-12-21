<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('project_conversion_items')) {
            Schema::create('project_conversion_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->string('kode', 50); // dipakai di template BA: {{konversi.kode}}
                $table->string('nama', 100);
                $table->string('satuan', 20)->default('unit');
                $table->unsignedSmallInteger('urutan')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->foreign('project_id', 'fk_project_conversion_items_project')
                    ->references('id')->on('projects')->onDelete('cascade');
                $table->unique(['project_id', 'kode'], 'project_conversion_items_project_kode_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_conversion_items');
    }
};
