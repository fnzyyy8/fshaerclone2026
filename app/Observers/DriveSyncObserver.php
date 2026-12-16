<?php

namespace App\Observers;

use App\Models\BaseModuleModel;
use App\Models\CalonPelanggan;
use App\Services\DriveSyncService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the stakeholder Google Drives (DriveSyncService) up to date, after the transaction commits.
 * Only a module (SK / SR / Gas In) approved by CGP (after the tracer) is written: its files are
 * sent and the data spreadsheet of the project's connections is rewritten. Other saves (a new or
 * edited customer, a tracer approval) write nothing: the spreadsheet catches up at the next CGP
 * approval, or with "Sync" on the Drive connection page.
 */
class DriveSyncObserver
{
    public function __construct(private readonly DriveSyncService $sync) {}

    public function saved(Model $record): void
    {
        if ($record instanceof BaseModuleModel && ($record->wasChanged('cgp_approved_at') || $record->wasRecentlyCreated)
            && $record->cgp_approved_at !== null && $record->tracer_approved_at !== null && $record->reff_id_pelanggan) {
            $reffId = (string) $record->reff_id_pelanggan;
            $module = $record->getModuleName();
            $sync = $this->sync;
            DB::afterCommit(fn () => $sync->queueCustomer($reffId, $module));
            $this->queueSheets($record);
        }
    }

    private function queueSheets(BaseModuleModel $record): void
    {
        $projectId = CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', $record->reff_id_pelanggan)->value('project_id');
        $sync = $this->sync;
        DB::afterCommit(fn () => $sync->queueProjectSheets($projectId));
    }
}
