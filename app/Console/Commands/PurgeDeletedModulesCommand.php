<?php

namespace App\Console\Commands;

use App\Models\BaReview;
use App\Models\GasInData;
use App\Models\PhotoApproval;
use App\Models\SkData;
use App\Models\SrData;
use App\Services\CustomerProgressService;
use App\Services\ModuleRecordService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * One-off clean-up for SK / SR / Gas In records deleted before deleting became permanent:
 * the soft-deleted rows themselves and the photo approvals / BA reviews they left behind,
 * which kept customers in the review queues and were taken over by a new record.
 */
class PurgeDeletedModulesCommand extends Command
{
    protected $signature = 'aergas:purge-deleted-modules {--dry-run : Only show what would be deleted}';

    protected $description = 'Delete soft-deleted SK/SR/Gas In records for good, with their leftover photo approvals and BA reviews';

    /** @var array<string, class-string<Model>> photo_approvals.module_name => model */
    private const MODULES = ['sk' => SkData::class, 'sr' => SrData::class, 'gas_in' => GasInData::class];

    public function handle(ModuleRecordService $records, CustomerProgressService $progress): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $touched = [];

        foreach (self::MODULES as $module => $model) {
            $trashed = $model::onlyTrashed()->withoutGlobalScope('project')->get();
            foreach ($trashed as $record) {
                $reff = (string) $record->reff_id_pelanggan;
                $live = $model::withoutGlobalScope('project')->where('reff_id_pelanggan', $reff)->exists();
                $this->line(sprintf('%s %s #%d%s', $module, $reff, $record->id, $live ? ' (record baru ada: hanya baris lama)' : ''));
                $touched[$reff] = true;

                if ($dryRun) {
                    continue;
                }
                // A newer record of the customer owns the photo approvals now: keep them.
                $live ? $record->forceDelete() : $records->delete($record);
            }

            // Approvals and BA reviews of a module the customer no longer has.
            $orphanReffs = PhotoApproval::where('module_name', $module)
                ->whereNotIn('reff_id_pelanggan', $model::withoutGlobalScope('project')->select('reff_id_pelanggan'))
                ->distinct()->pluck('reff_id_pelanggan')
                ->merge(BaReview::where('module_name', $module)
                    ->whereNotIn('reff_id_pelanggan', $model::withoutGlobalScope('project')->select('reff_id_pelanggan'))
                    ->distinct()->pluck('reff_id_pelanggan'))
                ->unique();

            foreach ($orphanReffs as $reff) {
                $this->line(sprintf('%s %s: approval/BA review yatim', $module, $reff));
                $touched[$reff] = true;

                if ($dryRun) {
                    continue;
                }
                $photos = PhotoApproval::where('module_name', $module)->where('reff_id_pelanggan', $reff);
                $folders = $records->photoFolders($photos->pluck('storage_path'));
                $photos->delete();
                BaReview::where('module_name', $module)->where('reff_id_pelanggan', $reff)->delete();
                $records->deleteFolders($folders);
            }
        }

        if (! $dryRun) {
            foreach (array_keys($touched) as $reff) {
                $progress->recalc((string) $reff);
            }
        }

        $this->info(sprintf('%d pelanggan %s.', count($touched), $dryRun ? 'akan dibersihkan (dry run)' : 'dibersihkan'));

        return self::SUCCESS;
    }
}
