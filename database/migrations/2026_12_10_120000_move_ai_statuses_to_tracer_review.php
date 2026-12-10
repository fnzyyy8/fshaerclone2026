<?php

use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * AI photo validation is gone: tracers review every photo. Photos still in an AI status
 * (ai_pending, ai_approved, ai_rejected) go to tracer review, and modules that were in
 * ai_validation, or rejected only because of AI, are recalculated from their photos.
 *
 * Data only: the ai_* columns and the photo_status enum values stay until they are dropped
 * in a later migration. Not reversible: which photos were ai_rejected is not kept.
 * Back up the database before running this in production.
 */
return new class extends Migration
{
    private const AI_PHOTO_STATUSES = ['ai_pending', 'ai_approved', 'ai_rejected'];

    private const MODULE_MODELS = [
        'sk' => SkData::class,
        'sr' => SrData::class,
        'gas_in' => GasInData::class,
    ];

    public function up(): void
    {
        $affected = DB::table('photo_approvals')
            ->whereIn('photo_status', self::AI_PHOTO_STATUSES)
            ->select('reff_id_pelanggan', 'module_name')
            ->distinct()
            ->get();

        DB::table('photo_approvals')
            ->where('photo_status', 'ai_rejected')
            ->update(['rejection_reason' => null]);

        DB::table('photo_approvals')
            ->whereIn('photo_status', self::AI_PHOTO_STATUSES)
            ->update(['photo_status' => 'tracer_pending', 'updated_at' => now()]);

        foreach (self::MODULE_MODELS as $moduleName => $modelClass) {
            $table = (new $modelClass)->getTable();
            DB::table($table)->where('module_status', 'ai_validation')->update(['module_status' => 'tracer_review']);
            DB::table($table)->where('overall_photo_status', 'ai_validation')->update(['overall_photo_status' => 'tracer_review']);

            $reffIds = $affected->where('module_name', $moduleName)->pluck('reff_id_pelanggan')->unique();
            if ($reffIds->isEmpty()) {
                continue;
            }

            $modelClass::withoutGlobalScopes()
                ->whereIn('reff_id_pelanggan', $reffIds)
                ->get()
                ->each(function ($module) {
                    try {
                        $module->syncModuleStatusFromPhotos();
                    } catch (Throwable $e) {
                        Log::warning('move_ai_statuses: module recalc failed', [
                            'module' => $module->getTable(),
                            'reff_id' => $module->reff_id_pelanggan,
                            'error' => $e->getMessage(),
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        // Data migration: the previous AI statuses cannot be restored.
    }
};
