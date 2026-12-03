<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcast popups that super admins send to users when they open the app.
 *
 * A broadcast and everything hanging off it (recipients, views and its image
 * file) is deleted once it has expired or, for show-once broadcasts, once every
 * recipient has seen it. See App\Services\BroadcastService::prune().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150)->nullable();
            $table->text('message')->nullable();
            $table->string('image_path')->nullable();
            // once: each user sees it a single time; every_login: shown again after each login
            $table->string('display_mode', 20);
            // all: every active user; selected: only users in broadcast_recipients
            $table->string('audience', 20);
            $table->timestamp('expires_at')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('broadcast_recipients', function (Blueprint $table) {
            $table->foreignId('broadcast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['broadcast_id', 'user_id']);
        });

        Schema::create('broadcast_views', function (Blueprint $table) {
            $table->foreignId('broadcast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('view_count')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->primary(['broadcast_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_views');
        Schema::dropIfExists('broadcast_recipients');
        Schema::dropIfExists('broadcasts');
    }
};
