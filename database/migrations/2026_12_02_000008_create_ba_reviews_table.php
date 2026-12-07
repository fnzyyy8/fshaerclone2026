<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ba_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('reff_id_pelanggan', 50);
            $table->string('module_name', 30); // sk | sr | gas_in
            $table->string('ba_type', 40); // ba_sk | ba_sr | ba_mgrt | ba_gas_in
            $table->string('review_status', 30)->default('tracer_pending'); // tracer_pending | tracer_rejected | cgp_pending | cgp_approved | cgp_rejected

            $table->unsignedBigInteger('tracer_user_id')->nullable();
            $table->timestamp('tracer_approved_at')->nullable();
            $table->timestamp('tracer_rejected_at')->nullable();
            $table->text('tracer_notes')->nullable();

            $table->unsignedBigInteger('cgp_user_id')->nullable();
            $table->timestamp('cgp_approved_at')->nullable();
            $table->timestamp('cgp_rejected_at')->nullable();
            $table->text('cgp_notes')->nullable();

            $table->timestamp('generated_at')->nullable();
            $table->unsignedBigInteger('generated_by')->nullable();
            $table->timestamps();

            $table->foreign('reff_id_pelanggan', 'fk_ba_rev_reff_pelanggan')
                ->references('reff_id_pelanggan')
                ->on('calon_pelanggan')
                ->onDelete('cascade');

            $table->foreign('tracer_user_id', 'fk_ba_rev_tracer_user')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('cgp_user_id', 'fk_ba_rev_cgp_user')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('generated_by', 'fk_ba_rev_generated_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            $table->unique(['reff_id_pelanggan', 'ba_type'], 'uq_ba_rev_customer_type');
            $table->index(['module_name', 'review_status'], 'idx_ba_rev_module_status');
            $table->index(['reff_id_pelanggan', 'module_name'], 'idx_ba_rev_customer_module');
        });

        // Backfill: setiap BA yang sudah ditandatangani pelanggan otomatis masuk antrian review Tracer
        if (Schema::hasTable('ba_signatures')) {
            $moduleMap = [
                'ba_sk' => 'sk',
                'ba_sr' => 'sr',
                'ba_mgrt' => 'sr',
                'ba_gas_in' => 'gas_in',
            ];

            $existingSignatures = DB::table('ba_signatures')
                ->where('signer_role', 'pelanggan')
                ->get(['reff_id_pelanggan', 'ba_type', 'signed_at', 'signed_by_user_id']);

            $now = now();
            foreach ($existingSignatures as $sig) {
                $moduleName = $moduleMap[$sig->ba_type] ?? null;
                if (! $moduleName) {
                    continue;
                }

                DB::table('ba_reviews')->insertOrIgnore([
                    'reff_id_pelanggan' => $sig->reff_id_pelanggan,
                    'module_name' => $moduleName,
                    'ba_type' => $sig->ba_type,
                    'review_status' => 'tracer_pending',
                    'generated_at' => $sig->signed_at ?? $now,
                    'generated_by' => $sig->signed_by_user_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ba_reviews');
    }
};
