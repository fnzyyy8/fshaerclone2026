<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Google Drive connections of stakeholders (DriveConnectionService): each one is an Apps Script
 * Web App deployed in the stakeholder's own Google account, with its own token, for the
 * chosen projects and contents. Admin can disconnect / reconnect it or replace its token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drive_connections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            // Google account allowed to connect: the Web App must run as this account.
            $table->string('approved_email');
            $table->text('token');                       // encrypted (DriveConnection casts)
            $table->string('webapp_url', 500)->nullable();
            $table->json('contents');                    // documents, photos, isometric, spreadsheet
            $table->string('status', 20)->default('pending')->index();
            $table->string('connected_email')->nullable();
            $table->string('folder_url', 500)->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('drive_connection_project', function (Blueprint $table) {
            $table->foreignId('drive_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->primary(['drive_connection_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drive_connection_project');
        Schema::dropIfExists('drive_connections');
    }
};
