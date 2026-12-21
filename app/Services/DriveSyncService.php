<?php

namespace App\Services;

use App\Jobs\SendCustomerToDrive;
use App\Jobs\SyncDriveSpreadsheet;
use App\Models\BaSignature;
use App\Models\CalonPelanggan;
use App\Models\DriveConnection;
use App\Models\DriveUpload;
use App\Models\PhotoApproval;
use App\Support\Customers\CustomerSheet;
use App\Support\Modules\ModuleFileName;
use Illuminate\Support\Facades\Storage;

/**
 * Sends the final files of customers to the active stakeholder Drive connections of their
 * project (DriveConnectionService does the signed request). A module is sent once it is
 * approved by the tracer and then CGP (CustomerDownloadService::approvedModules):
 *   01. SK/Nama_IdReff, 02. SR/Nama_IdReff, 03. GasIn/Nama_IdReff  documents and photos;
 *   04. Excel Calon Pelanggan                                      data spreadsheet (no links),
 *                                                                  rewritten on every customer change.
 * Every file is logged in drive_uploads; a file already sent is skipped unless resent.
 */
class DriveSyncService
{
    public const SHEET_NAME = 'Data Calon Pelanggan';

    private const DOC_COLUMNS = [
        'SK - Tgl CGP Approval' => ['sk', [
            'PNEUMATIC SK START' => 'pneumatic_start',
            'PNEUMATIC SK FINISH' => 'pneumatic_finish',
            'VALVE SK' => 'valve',
        ]],
        'SR - Tgl CGP Approval' => ['sr', [
            'PNEUMATIC SR START' => 'pneumatic_start',
            'PNEUMATIC SR FINISH' => 'pneumatic_finish',
            'JENIS TAPPING SR' => 'jenis_tapping',
            'MGRT' => 'mgrt',
            'PONDASI SR' => 'pondasi',
        ]],
        'GasIn - Tgl CGP Approval' => ['gas_in', [
            'BUBBLE TEST GAS IN' => 'foto_bubble_test',
            'REGULATOR GAS IN' => 'foto_regulator',
            'KOMPOR MENYALA GAS IN' => 'foto_kompor_menyala',
        ]],
    ];

    public function __construct(
        private readonly DriveConnectionService $drive,
        private readonly CustomerDocumentService $documents,
        private readonly ComprehensiveExportService $report,
    ) {}

    /**
     * Queues a module of a customer for every active connection of its project. $resend sends
     * the files again even when they were sent before (a new CGP approval).
     */
    public function queueCustomer(string $reffId, string $module, bool $resend = true): int
    {
        $projectId = CalonPelanggan::withoutGlobalScopes()->where('reff_id_pelanggan', $reffId)->value('project_id');
        if (! $projectId) {
            return 0;
        }
        $connections = DriveConnection::query()
            ->where('status', DriveConnection::STATUS_ACTIVE)
            ->whereHas('projects', fn ($q) => $q->whereKey($projectId))
            ->get();
        $since = $resend ? now()->getTimestamp() : null;
        foreach ($connections as $connection) {
            SendCustomerToDrive::dispatch($connection->id, $reffId, $module, $since);
        }

        return $connections->count();
    }

    /**
     * Queues every approved module of the connection's projects that is not sent yet (also
     * the failed and the missed ones while disconnected), and the spreadsheet.
     *
     * @return int customers queued
     */
    public function queueConnection(DriveConnection $connection): int
    {
        if (! $connection->isActive()) {
            return 0;
        }
        $count = 0;
        CustomerDownloadService::scopeDownloadable(CalonPelanggan::withoutGlobalScopes())
            ->whereIn('project_id', $connection->projects()->pluck('projects.id'))
            ->with(['skData', 'srData', 'gasInData'])
            ->chunkById(200, function ($customers) use ($connection, &$count) {
                foreach ($customers as $customer) {
                    foreach (CustomerDownloadService::approvedModules($customer) as $module) {
                        SendCustomerToDrive::dispatch($connection->id, $customer->reff_id_pelanggan, $module, null);
                    }
                    $count++;
                }
            });
        $this->queueSheet($connection);

        return $count;
    }

    /** Queues again the customer modules with a failed file (and the spreadsheet when it failed). */
    public function retryFailed(DriveConnection $connection): int
    {
        $failed = DriveUpload::where('drive_connection_id', $connection->id)
            ->where('status', DriveUpload::STATUS_FAILED)
            ->select('reff_id_pelanggan', 'module')->distinct()->get();
        foreach ($failed as $row) {
            if ($row->module === 'spreadsheet') {
                $this->queueSheet($connection);
            } else {
                SendCustomerToDrive::dispatch($connection->id, $row->reff_id_pelanggan, $row->module, null);
            }
        }

        return $failed->count();
    }

    /** Queues the spreadsheet of every active connection of the project (customer data changed). */
    public function queueProjectSheets(?int $projectId): void
    {
        if (! $projectId) {
            return;
        }
        DriveConnection::query()
            ->where('status', DriveConnection::STATUS_ACTIVE)
            ->whereHas('projects', fn ($q) => $q->whereKey($projectId))
            ->get()
            ->each(fn (DriveConnection $c) => $this->queueSheet($c));
    }

    public function queueSheet(DriveConnection $connection): void
    {
        if ($connection->isActive() && in_array('spreadsheet', $connection->contents ?? [], true)) {
            SyncDriveSpreadsheet::dispatch($connection->id);
        }
    }

    /**
     * Sends the files of one module of a customer to the connection. A file sent after $since
     * (or at all, when $since is null) is skipped, so a retry only sends what is missing.
     *
     * @return array{sent: int, failed: int, skipped: int}
     */
    public function sendCustomer(DriveConnection $connection, string $reffId, string $module, ?int $since = null): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        $customer = CalonPelanggan::withoutGlobalScopes()->with(['skData', 'srData', 'gasInData'])->where('reff_id_pelanggan', $reffId)->first();
        if (! $connection->isActive() || ! $customer || ! isset(DriveConnection::FOLDERS[$module])
            || ! in_array($module, CustomerDownloadService::approvedModules($customer), true)
            || ! $connection->projects()->whereKey($customer->project_id)->exists()) {
            return $result;
        }

        $record = ['sk' => $customer->skData, 'sr' => $customer->srData, 'gas_in' => $customer->gasInData][$module] ?? null;
        $path = [DriveConnection::FOLDERS[$module], DriveConnection::customerFolder((string) $customer->nama_pelanggan, $reffId, $record?->cgp_approved_at)];
        foreach ($this->files($customer, $module, $connection->contents ?? []) as $file) {
            $log = DriveUpload::firstOrNew([
                'drive_connection_id' => $connection->id,
                'reff_id_pelanggan' => $reffId,
                'module' => $module,
                'item_key' => $file['key'],
            ]);
            if ($log->status === DriveUpload::STATUS_SENT && ($since === null || $log->sent_at?->getTimestamp() >= $since)) {
                $result['skipped']++;

                continue;
            }
            $log->file_name = $file['name'];
            $this->upload($connection, $log, fn () => [
                'path' => $path,
                'name' => $file['name'],
                ...($file['content'])(),
            ], 'upload') ? $result['sent']++ : $result['failed']++;
        }

        return $result;
    }

    /**
     * Writes the data spreadsheet of the connection's projects, every customer (not only the
     * approved ones), with the tabs of the customer export: "Laporan" (without photo links) and
     * "Data Pelanggan"; null when the connection is off or does not receive it.
     */
    public function sendSheet(DriveConnection $connection): ?bool
    {
        if (! $connection->isActive() || ! in_array('spreadsheet', $connection->contents ?? [], true)) {
            return null;
        }
        $log = DriveUpload::firstOrNew([
            'drive_connection_id' => $connection->id,
            'reff_id_pelanggan' => DriveUpload::SHEET_REFF,
            'module' => 'spreadsheet',
            'item_key' => 'sheet',
        ]);
        $log->file_name = self::SHEET_NAME;

        return $this->upload($connection, $log, function () use ($connection) {
            $customers = CalonPelanggan::withoutGlobalScopes()
                ->whereIn('project_id', $connection->projects()->pluck('projects.id'))
                ->with(['skData', 'srData', 'gasInData'])
                ->latest('tanggal_registrasi')
                ->get();

            $report = $this->report->table($customers, photoLinks: false);
            $ids = $this->driveFileIds($connection);

            return [
                'path' => [DriveConnection::FOLDERS['spreadsheet']],
                'name' => self::SHEET_NAME,
                'sheets' => [
                    ['title' => 'Laporan',
                        'headings' => $this->withPhotoHeadings($report['headings']),
                        'rows' => $customers->values()->map(fn (CalonPelanggan $c, int $i) => $this->withPhotoLinks($report['rows'][$i], $report['headings'], (string) $c->reff_id_pelanggan, $ids))->all()],
                    [
                        'title' => 'Data Pelanggan',
                        'headings' => CustomerSheet::headings(),
                        'rows' => $customers->map(fn (CalonPelanggan $c) => array_map(fn ($v) => $v === null ? '' : (string) $v, array_values(CustomerSheet::row($c))))->all(),
                    ],
                ],
            ];
        }, 'sheet');
    }

    private function driveFileIds(DriveConnection $connection): array
    {
        return DriveUpload::query()
            ->where('drive_connection_id', $connection->id)
            ->where('status', DriveUpload::STATUS_SENT)
            ->whereNotNull('drive_file_id')
            ->get(['reff_id_pelanggan', 'module', 'item_key', 'drive_file_id'])
            ->mapWithKeys(fn (DriveUpload $u) => ["{$u->reff_id_pelanggan}|{$u->module}|{$u->item_key}" => $u->drive_file_id])
            ->all();
    }

    private function withPhotoHeadings(array $headings): array
    {
        $result = [];
        foreach ($headings as $heading) {
            $result[] = $heading;

            foreach (self::DOC_COLUMNS[$heading][1] ?? [] as $title => $field) {
                $result[] = $title;
            }

        }

        return $result;
    }

    private function withPhotoLinks(array $row, array $headings, string $reffId, array $ids): array
    {
        $result = [];
        foreach ($row as $i => $value) {
            $result[] = $value;
            [$module, $photos] = self::DOC_COLUMNS[$headings[$i]] ?? [null, []];
            foreach ($photos as $field) {
                $id = $ids["{$reffId}|{$module}|photo:{$field}"] ?? null;
                $result[] = $id ? "https://drive.google.com/file/d/{$id}/view" : '';

            }
        }

        return $result;
    }

    /**
     * Files of a customer module for the connection's contents, the content built only when sent.
     *
     * @param  list<string>  $contents
     * @return list<array{key: string, name: string, content: callable(): array{mime: string, data: string}}>
     */
    public function files(CalonPelanggan $customer, string $module, array $contents): array
    {
        $files = [];
        $name = (string) $customer->nama_pelanggan;
        $reffId = (string) $customer->reff_id_pelanggan;
        // One isometric per module: the uploaded one (gambar / scan) or the one drawn in the app.
        $uploadedIso = $this->uploadedIsometric($reffId, $module);
        if (in_array('documents', $contents, true)) {
            foreach (CustomerDownloadService::DOC_MODULES as $docType => $docModule) {
                $baType = CustomerDocumentService::DOC_TYPES[$docType] ?? null;
                if ($docModule !== $module || ! $baType || ($uploadedIso && in_array($baType, [BaSignature::ISO_SK, BaSignature::ISO_SR], true))) {
                    continue;
                }
                $files[] = [
                    'key' => "doc:{$docType}",
                    'name' => ModuleFileName::document($baType, $name, $reffId),
                    'content' => fn () => ['mime' => 'application/pdf', 'data' => base64_encode($this->documents->render($customer, $baType)['pdf'])],
                ];
            }
        }

        $wantPhotos = in_array('photos', $contents, true);
        $wantIsometric = in_array('isometric', $contents, true);
        if (! $wantPhotos && ! $wantIsometric) {
            return $files;
        }
        $slots = [];
        foreach (CustomerDownloadService::photoOptions([$module]) as $option) {
            foreach ($option['slots'] as $slot) {
                if ($slot['isometric'] ? $wantIsometric && $uploadedIso : $wantPhotos) {
                    $slots[explode(':', $slot['key'])[1]] = $slot['label'];
                }
            }
        }
        $disk = Storage::disk('public');
        PhotoApproval::withoutGlobalScopes()
            ->where('reff_id_pelanggan', $customer->reff_id_pelanggan)
            ->where('module_name', $module)
            ->whereIn('photo_field_name', array_keys($slots))
            ->whereNotNull('storage_path')
            ->get(['photo_field_name', 'storage_path'])
            ->each(function (PhotoApproval $photo) use ($disk, $module, $name, $reffId, &$files) {
                if (! $disk->exists($photo->storage_path)) {
                    return;
                }
                $ext = strtolower(pathinfo($photo->storage_path, PATHINFO_EXTENSION)) ?: 'jpg';
                $files[] = [
                    'key' => "photo:{$photo->photo_field_name}",
                    'name' => ModuleFileName::photo($module, $photo->photo_field_name, $name, $reffId, $ext),
                    'content' => fn () => [
                        'mime' => $disk->mimeType($photo->storage_path) ?: 'application/octet-stream',
                        'data' => base64_encode($disk->get($photo->storage_path)),
                    ],
                ];
            });

        return $files;
    }

    /** True when the module's isometric is an upload (gambar / scan), false when drawn in the app. */
    private function uploadedIsometric(string $reffId, string $module): bool
    {
        $isoType = ['sk' => BaSignature::ISO_SK, 'sr' => BaSignature::ISO_SR][$module] ?? null;

        return $isoType !== null && app(BaSignatureService::class)->withoutScannedIsometrics($reffId, [$isoType]) === [];
    }

    /** Sends one file and records the outcome in its log row. */
    private function upload(DriveConnection $connection, DriveUpload $log, callable $payload, string $action): bool
    {
        $log->attempts++;
        try {
            $answer = $this->drive->send($connection, $action, $payload());
            $log->fill(['status' => DriveUpload::STATUS_SENT, 'drive_file_id' => $answer['file_id'] ?? null, 'error' => null, 'sent_at' => now()]);
        } catch (\Throwable $e) {
            $log->fill(['status' => DriveUpload::STATUS_FAILED, 'error' => mb_substr($e->getMessage(), 0, 1000)]);
        }
        $log->save();

        return $log->status === DriveUpload::STATUS_SENT;
    }

    /** Latest sends of the connection and counts per status (connection page). */
    public function summary(DriveConnection $connection, int $limit = 50): array
    {
        $counts = DriveUpload::where('drive_connection_id', $connection->id)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'counts' => [
                'sent' => (int) ($counts[DriveUpload::STATUS_SENT] ?? 0),
                'failed' => (int) ($counts[DriveUpload::STATUS_FAILED] ?? 0),
            ],
            'recent' => DriveUpload::where('drive_connection_id', $connection->id)
                ->orderByRaw("status = 'failed' desc")->latest('updated_at')->limit($limit)->get()
                ->map(fn (DriveUpload $u) => [
                    'id' => $u->id,
                    'reff_id_pelanggan' => $u->reff_id_pelanggan,
                    'module' => $u->module,
                    'file_name' => $u->file_name,
                    'status' => $u->status,
                    'error' => $u->error,
                    'attempts' => $u->attempts,
                    'updated_at' => $u->updated_at?->toIso8601String(),
                ])->values(),
        ];
    }
}
