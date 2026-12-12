<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Projects a broadcast belongs to.
 *
 * audience 'projects': shown to every active member of these projects, read when the
 * popup loads, so an account added to a project later also sees it.
 * audience 'selected': the projects the sender picked the accounts from. An admin only
 * sees and deletes broadcasts of their own projects (BroadcastRepository::adminList()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcast_projects', function (Blueprint $table) {
            $table->foreignId('broadcast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->primary(['broadcast_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_projects');
    }
};
