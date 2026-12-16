<?php

use App\Models\GasInData;
use App\Models\SkData;
use App\Models\SrData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A BA signed by the customer used to put a module in tracer review while its photos were
 * still drafts the field team had not sent. The status rule now keeps such a module a draft
 * (BaseModuleModel::recalcOverallPhotoStatus); this recalculates the modules saved in review
 * under the old rule, so the field team can submit their photos again.
 *
 * Data only, nothing to undo: the status is recalculated from the photos.
 */
return new class extends Migration
{
    private const MODULE_MODELS = [
        'sk' => SkData::class,
        'sr' => SrData::class,
        'gas_in' => GasInData::class,
    ];

    public function up(): void
    {
        foreach (self::MODULE_MODELS as $moduleName => $modelClass) {
            $reffIds = DB::table('photo_approvals')
                ->where('module_name', $moduleName)
                ->where('photo_status', 'draft')
                ->distinct()
                ->pluck('reff_id_pelanggan');

            if ($reffIds->isEmpty()) {
                continue;
            }

            $modelClass::withoutGlobalScopes()
                ->whereIn('reff_id_pelanggan', $reffIds)
                ->where('module_status', 'tracer_review')
                ->get()
                ->each(function ($module) {
                    try {
                        $module->syncModuleStatusFromPhotos();
                    } catch (Throwable $e) {
                        Log::warning('recalc_modules_in_review_with_draft_photos: module recalc failed', [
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
        // Data migration: the status follows the photos, nothing to restore.
    }
};
