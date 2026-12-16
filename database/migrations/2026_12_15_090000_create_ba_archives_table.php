<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A customer's document frozen once all its signatures are in (CustomerDocumentService): from
 * then on it is opened as stored, so a new template or changed data does not alter a signed
 * document. Removed when one of its signatures is cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ba_archives', function (Blueprint $table) {
            $table->id();
            $table->string('reff_id_pelanggan', 50);
            $table->string('ba_type', 30);
            $table->string('path');
            $table->unsignedInteger('size');
            $table->json('empty_fields')->nullable();
            $table->foreignId('ba_template_id')->nullable()->constrained('ba_templates')->nullOnDelete();
            $table->timestamps();

            $table->unique(['reff_id_pelanggan', 'ba_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ba_archives');
    }
};
