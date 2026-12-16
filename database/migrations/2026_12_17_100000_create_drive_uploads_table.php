<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Send log of the stakeholder Drive connections (DriveSyncService): one row per file per
 * connection, updated on every send, so failed files can be sent again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('drive_connection_id')->constrained()->cascadeOnDelete();
            $table->string('reff_id_pelanggan', 50);   // '-' for the spreadsheet
            $table->string('module', 20);              // sk, sr, gas_in, spreadsheet
            $table->string('item_key', 100);           // doc:ba_sk, photo:sk:valve, sheet
            $table->string('file_name');
            $table->string('status', 20)->default('pending')->index();
            $table->string('drive_file_id')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['drive_connection_id', 'reff_id_pelanggan', 'module', 'item_key'], 'drive_uploads_item_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_uploads');
    }
};
