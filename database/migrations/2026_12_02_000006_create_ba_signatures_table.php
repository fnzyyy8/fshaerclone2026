<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ba_signatures', function (Blueprint $table) {
            $table->id();
            $table->string('reff_id_pelanggan', 50);
            $table->string('ba_type', 40); // ba_sk, ba_sr, ba_mgrt, ba_gas_in, dll.
            $table->string('signer_role', 30)->default('pelanggan'); // pelanggan | petugas | instalatur
            $table->string('signer_name', 150)->nullable();
            $table->string('signature_path', 255);
            $table->timestamp('signed_at');
            $table->unsignedBigInteger('signed_by_user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->foreign('reff_id_pelanggan', 'fk_ba_sig_reff_pelanggan')
                ->references('reff_id_pelanggan')
                ->on('calon_pelanggan')
                ->onDelete('cascade');

            $table->foreign('signed_by_user_id', 'fk_ba_sig_signed_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

            // Setiap kombinasi (pelanggan + jenis BA + peran penandatangan) wajib punya record tanda tangan sendiri
            $table->unique(['reff_id_pelanggan', 'ba_type', 'signer_role'], 'uq_ba_sig_customer_type_role');
            $table->index(['reff_id_pelanggan', 'ba_type'], 'idx_ba_sig_customer_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ba_signatures');
    }
};
