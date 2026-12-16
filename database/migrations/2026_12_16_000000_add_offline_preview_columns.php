<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offline BA preview on the phone: the template's base PDF (placeholders blanked, their
 * positions in ba_templates.fields), and whether the customer signed while reading that
 * preview instead of the official document.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ba_templates', function (Blueprint $table) {
            $table->string('base_pdf_path')->nullable()->after('pdf_path');
        });
        Schema::table('ba_signatures', function (Blueprint $table) {
            $table->boolean('signed_on_preview')->default(false)->after('signed_at');
        });
    }

    public function down(): void
    {
        Schema::table('ba_templates', function (Blueprint $table) {
            $table->dropColumn('base_pdf_path');
        });
        Schema::table('ba_signatures', function (Blueprint $table) {
            $table->dropColumn('signed_on_preview');
        });
    }
};
