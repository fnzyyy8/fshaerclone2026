<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sk_conversion_values')) {
            Schema::create('sk_conversion_values', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sk_data_id');
                $table->unsignedBigInteger('project_conversion_item_id');
                $table->unsignedSmallInteger('jumlah');
                $table->timestamps();

                $table->foreign('sk_data_id', 'fk_sk_conversion_values_sk')
                    ->references('id')->on('sk_data')->onDelete('cascade');
                // An item in use cannot be deleted from the project, only deactivated.
                $table->foreign('project_conversion_item_id', 'fk_sk_conversion_values_item')
                    ->references('id')->on('project_conversion_items')->onDelete('restrict');
                $table->unique(['sk_data_id', 'project_conversion_item_id'], 'sk_conversion_values_sk_item_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sk_conversion_values');
    }
};
