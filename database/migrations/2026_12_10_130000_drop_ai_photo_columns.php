<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the columns left over from AI photo validation and removes the ai_* values from
 * photo_approvals.photo_status. Runs after 2026_12_10_120000_move_ai_statuses_to_tracer_review,
 * which moved existing ai_* photos to tracer review.
 *
 * down() restores the columns and enum values but not their data.
 * Back up the database before running this in production.
 */
return new class extends Migration
{
    private const PHOTO_APPROVAL_COLUMNS = [
        'ai_status', 'ai_score', 'ai_checks', 'ai_notes', 'ai_last_checked_at',
        'ai_confidence_score', 'ai_validation_result', 'ai_approved_at',
    ];

    private const MODULE_TABLES = ['sk_data', 'sr_data', 'gas_in_data'];

    private const PHOTO_STATUSES = [
        'draft', 'tracer_pending', 'tracer_rejected', 'tracer_approved',
        'cgp_pending', 'cgp_rejected', 'cgp_approved',
    ];

    private const AI_PHOTO_STATUSES = ['ai_pending', 'ai_rejected', 'ai_approved'];

    public function up(): void
    {
        // Safety net in case a photo got an ai_* status after the data migration ran.
        DB::table('photo_approvals')
            ->whereIn('photo_status', self::AI_PHOTO_STATUSES)
            ->update(['photo_status' => 'tracer_pending']);

        $this->setPhotoStatuses(self::PHOTO_STATUSES);

        Schema::table('photo_approvals', function (Blueprint $table) {
            $table->dropColumn(array_values(array_filter(
                self::PHOTO_APPROVAL_COLUMNS,
                fn ($c) => Schema::hasColumn('photo_approvals', $c)
            )));
        });

        foreach (self::MODULE_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'ai_overall_status')) {
                    $table->dropIndex(['ai_overall_status']);
                }
                $table->dropColumn(array_values(array_filter(
                    ['ai_overall_status', 'ai_checked_at'],
                    fn ($c) => Schema::hasColumn($tableName, $c)
                )));
            });
        }

        if (Schema::hasColumn('file_storages', 'ai_status')) {
            Schema::table('file_storages', function (Blueprint $table) {
                $table->dropColumn('ai_status');
            });
        }
    }

    public function down(): void
    {
        $this->setPhotoStatuses([
            'draft', 'ai_pending', 'ai_rejected', 'ai_approved',
            'tracer_pending', 'tracer_rejected', 'tracer_approved',
            'cgp_pending', 'cgp_rejected', 'cgp_approved',
        ]);

        Schema::table('photo_approvals', function (Blueprint $table) {
            $table->enum('ai_status', ['pending', 'passed', 'failed'])->default('pending');
            $table->decimal('ai_score', 5, 2)->nullable();
            $table->text('ai_checks')->nullable();
            $table->text('ai_notes')->nullable();
            $table->timestamp('ai_last_checked_at')->nullable();
            $table->decimal('ai_confidence_score', 5, 2)->nullable();
            $table->json('ai_validation_result')->nullable();
            $table->timestamp('ai_approved_at')->nullable();
        });

        foreach (self::MODULE_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->enum('ai_overall_status', ['pending', 'passed', 'flagged'])->default('pending')->index();
                $table->timestamp('ai_checked_at')->nullable();
            });
        }

        Schema::table('file_storages', function (Blueprint $table) {
            $table->enum('ai_status', ['pending', 'passed', 'failed'])->nullable();
        });
    }

    /** photo_status is a MySQL enum; other drivers store it as plain text and need no change. */
    private function setPhotoStatuses(array $statuses): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $list = implode(', ', array_map(fn ($s) => "'{$s}'", $statuses));
        DB::statement("ALTER TABLE photo_approvals MODIFY photo_status ENUM({$list}) NOT NULL DEFAULT 'draft'");
    }
};
