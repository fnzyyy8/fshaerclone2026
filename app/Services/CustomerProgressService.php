<?php

namespace App\Services;

use App\Models\CalonPelanggan;
use App\Models\GasInData;
use App\Models\PhotoApproval;
use App\Models\SkData;
use App\Models\SrData;
use Illuminate\Support\Facades\Log;

/**
 * A customer's progress_status and progress_percentage, worked out again from its SK / SR /
 * Gas In records. Called after every module status recalc (BaseModuleModel::syncModuleStatusFromPhotos)
 * and after a module is deleted, so progress also goes down on a reject, a re-upload or a delete.
 */
class CustomerProgressService
{
    /** module_name => [model, key in config('aergas_photos.modules')] */
    private const MODULES = [
        'sk' => [SkData::class, 'SK'],
        'sr' => [SrData::class, 'SR'],
        'gas_in' => [GasInData::class, 'GAS_IN'],
    ];

    public function recalc(string $reffId): void
    {
        try {
            $customer = CalonPelanggan::find($reffId);
            // A cancelled customer keeps its state.
            if (! $customer || $customer->status === 'batal' || $customer->progress_status === 'batal') {
                return;
            }

            $completed = [];
            foreach (self::MODULES as $module => [$model]) {
                $completed[$module] = $model::withoutGlobalScope('project')
                    ->where('reff_id_pelanggan', $reffId)
                    ->value('module_status') === 'completed';
            }

            $progress = match (true) {
                $completed['sk'] && $completed['sr'] && $completed['gas_in'] => 'done',
                $completed['sk'] && $completed['sr'] => 'gas_in',
                $completed['sk'] => 'sr',
                $customer->validated_at !== null || $customer->isValidated() => 'sk',
                default => 'validasi',
            };

            $customer->progress_status = $progress;
            $customer->progress_percentage = $this->percentage($reffId);
            if ($progress === 'done') {
                $customer->status = 'lanjut';
            }
            $customer->save();
        } catch (\Throwable $e) {
            Log::warning('CustomerProgressService recalc failed', ['reff_id' => $reffId, 'error' => $e->getMessage()]);
        }
    }

    /** CGP-approved required photos of the existing modules, out of every module's required photos. */
    private function percentage(string $reffId): float
    {
        $total = 0;
        $approved = 0;

        foreach (self::MODULES as $module => [$model, $configKey]) {
            $required = (int) config("aergas_photos.modules.{$configKey}.min_required_slots", 0);
            $total += $required;

            $exists = $model::withoutGlobalScope('project')->where('reff_id_pelanggan', $reffId)->exists();
            if (! $exists || $required === 0) {
                continue;
            }

            $count = PhotoApproval::where('reff_id_pelanggan', $reffId)
                ->where('module_name', $module)
                ->where('photo_status', 'cgp_approved')
                ->distinct()
                ->count('photo_field_name');
            $approved += min($count, $required);
        }

        return $total > 0 ? round($approved / $total * 100, 2) : 0.0;
    }
}
