<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectStorageUsage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Measures how much storage a project uses: its files on disk (photos, BA signatures,
 * SPK documents) plus an estimate of its database rows. User accounts and their data
 * (sessions, tokens, notifications, roles) are not counted.
 *
 * Files are read from disk one by one, so this runs from the scheduler or a queued job
 * (projects:measure-storage, MeasureProjectStorage), never during a page request.
 */
class ProjectStorageService
{
    /** Files whose path is relative to storage/app (signatures, SPK documents), not to a disk. */
    private const APP_ROOT = '__app__';

    /** Tables never counted: links to users, broadcast targets, and this measurement itself. */
    private const EXCLUDED_TABLES = ['project_user', 'broadcast_projects', 'project_storage_usages'];

    /** @var array<string, array{bytes: int, rows: int}>|null table sizes from information_schema, read once per run */
    private ?array $tableStats = null;

    /** Measures every project; returns how many were measured. */
    public function measureAll(): int
    {
        $count = 0;
        foreach (Project::query()->orderBy('id')->get() as $project) {
            $this->measure($project);
            $count++;
        }

        return $count;
    }

    public function measure(Project $project): ProjectStorageUsage
    {
        ['bytes' => $fileBytes, 'count' => $fileCount, 'breakdown' => $breakdown] = $this->measureFiles($project);
        $dbBytes = $this->estimateDatabase($project);
        $breakdown['Database'] = $dbBytes;

        return ProjectStorageUsage::updateOrCreate(['project_id' => $project->id], [
            'file_bytes' => $fileBytes,
            'file_count' => $fileCount,
            'db_bytes' => $dbBytes,
            'total_bytes' => $fileBytes + $dbBytes,
            'breakdown' => array_filter($breakdown),
            'measured_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------- files

    /** @return array{bytes: int, count: int, breakdown: array<string, int>} */
    private function measureFiles(Project $project): array
    {
        $seen = [];
        $breakdown = [];
        $count = 0;

        foreach ($this->fileSources($project) as [$label, $query]) {
            foreach ($query->cursor() as $row) {
                [$disk, $path] = $this->locate($row);
                if ($path === null || isset($seen["{$disk}|{$path}"])) {
                    continue;
                }
                $seen["{$disk}|{$path}"] = true;

                $size = $this->sizeOf($disk, $path);
                if ($size > 0) {
                    $breakdown[$label] = ($breakdown[$label] ?? 0) + $size;
                    $count++;
                }
            }
        }

        return ['bytes' => array_sum($breakdown), 'count' => $count, 'breakdown' => $breakdown];
    }

    /**
     * Queries of the project's file rows, each with a label for the breakdown.
     * Every row selects `disk`, `path` and `url` (url: legacy photos with only photo_url).
     *
     * @return list<array{0: string, 1: Builder}>
     */
    private function fileSources(Project $project): array
    {
        $reff = $this->reffIds($project);
        $photo = fn (string $module) => DB::table('photo_approvals')
            ->where('module_name', $module)
            ->whereIn('reff_id_pelanggan', $reff)
            ->select(['storage_disk as disk', 'storage_path as path', 'photo_url as url']);

        return [
            ['Foto SK', $photo('sk')],
            ['Foto SR', $photo('sr')],
            ['Foto Gas In', $photo('gas_in')],
            ['Foto Jalur', $this->jalurPhotos($project)->select(['storage_disk as disk', 'storage_path as path', 'photo_url as url'])],
            ['Foto HSE', DB::table('hse_photos')
                ->whereIn('daily_report_id', $this->hseReportIds($project))
                ->select(['storage_disk as disk', 'storage_path as path', 'photo_url as url'])],
            ['Tanda Tangan BA', DB::table('ba_signatures')
                ->whereIn('reff_id_pelanggan', $reff)
                ->selectRaw('? as disk, signature_path as path, null as url', [self::APP_ROOT])],
            ['Dokumen SPK', DB::table('project_spks')
                ->where('project_id', $project->id)
                ->whereNotNull('file_path')
                ->selectRaw('? as disk, file_path as path, null as url', [self::APP_ROOT])
                ->union(DB::table('projects')
                    ->where('id', $project->id)
                    ->whereNotNull('spk_file_path')
                    ->selectRaw('? as disk, spk_file_path as path, null as url', [self::APP_ROOT]))],
            ['File Lain', DB::table('file_storages')
                ->whereIn('reff_id_pelanggan', $reff)
                ->where(fn (Builder $q) => $q->whereNull('status')->orWhere('status', '!=', 'deleted'))
                ->selectRaw('storage_disk as disk, coalesce(storage_path, file_path) as path, url')],
        ];
    }

    /** @return array{0: string, 1: string|null} disk and path of a file row; legacy rows only have a /storage/ URL */
    private function locate(object $row): array
    {
        $disk = $row->disk ?: 'public';
        $path = $row->path ? ltrim((string) $row->path, '/') : null;

        if ($path === null && $row->url && str_contains((string) $row->url, '/storage/')) {
            $path = ltrim(substr((string) $row->url, strpos((string) $row->url, '/storage/') + 9), '/');
            $disk = 'public';
        }

        return [$disk, $path ?: null];
    }

    private function sizeOf(string $disk, string $path): int
    {
        try {
            if ($disk === self::APP_ROOT) {
                $absolute = storage_path('app/'.$path);

                return is_file($absolute) ? (int) filesize($absolute) : 0;
            }

            $storage = Storage::disk($disk);

            return $storage->exists($path) ? (int) $storage->size($path) : 0;
        } catch (Throwable $e) {
            // Unknown disk (e.g. a Google Drive photo from before the move): not on this server.
            Log::debug('Project storage: file skipped', ['disk' => $disk, 'path' => $path, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    // ---------------------------------------------------------------- database

    /**
     * The project's rows in every table linked to it (found by column name, so new tables
     * are counted too), each multiplied by that table's average row size incl. indexes.
     */
    private function estimateDatabase(Project $project): int
    {
        $links = [
            'project_id' => fn () => [$project->id],
            'reff_id_pelanggan' => fn () => $this->reffIds($project),
            'cluster_id' => fn () => $this->clusterIds($project),
            'line_number_id' => fn () => $this->lineNumberIds($project),
            'daily_report_id' => fn () => $this->hseReportIds($project),
        ];

        $bytes = $this->rowBytes('projects', 1);

        foreach ($this->linkedTables(array_keys($links)) as $table => $column) {
            $query = DB::table($table)->whereIn($column, $links[$column]());

            // Jalur photos point to their record by module_record_id, not by reff_id_pelanggan.
            if ($table === 'photo_approvals') {
                $query->orWhereIn('id', $this->jalurPhotos($project)->select('id'));
            }

            $bytes += $this->rowBytes($table, $query->count());
        }

        return $bytes;
    }

    /**
     * Tables with one of the link columns, each with the first one it has (by priority).
     *
     * @param  list<string>  $columns
     * @return array<string, string> table => column
     */
    private function linkedTables(array $columns): array
    {
        $rows = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->whereIn('COLUMN_NAME', $columns)
            ->whereNotIn('TABLE_NAME', [...self::EXCLUDED_TABLES, 'projects'])
            ->get(['TABLE_NAME as table_name', 'COLUMN_NAME as column_name']);

        $tables = [];
        foreach ($columns as $column) {
            foreach ($rows->where('column_name', $column) as $row) {
                $tables[$row->table_name] ??= $column;
            }
        }

        return $tables;
    }

    /** Estimated bytes of $rows rows of the table: data + index size divided by its row count. */
    private function rowBytes(string $table, int $rows): int
    {
        if ($rows === 0) {
            return 0;
        }

        $this->tableStats ??= DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->get(['TABLE_NAME as name', 'TABLE_ROWS as table_rows', 'DATA_LENGTH as data', 'INDEX_LENGTH as idx'])
            ->mapWithKeys(fn ($t) => [$t->name => ['bytes' => (int) $t->data + (int) $t->idx, 'rows' => (int) $t->table_rows]])
            ->all();

        $stats = $this->tableStats[$table] ?? null;
        if (! $stats) {
            return 0;
        }

        // TABLE_ROWS is an InnoDB estimate (0 for small tables): never divide by less than the real count.
        $tableRows = max($stats['rows'], DB::table($table)->count(), 1);

        return (int) round($stats['bytes'] / $tableRows * $rows);
    }

    // ---------------------------------------------------------------- id subqueries

    private function reffIds(Project $project): Builder
    {
        return DB::table('calon_pelanggan')->where('project_id', $project->id)->select('reff_id_pelanggan');
    }

    private function clusterIds(Project $project): Builder
    {
        return DB::table('jalur_clusters')->where('project_id', $project->id)->select('id');
    }

    private function lineNumberIds(Project $project): Builder
    {
        return DB::table('jalur_line_numbers')->whereIn('cluster_id', $this->clusterIds($project))->select('id');
    }

    private function hseReportIds(Project $project): Builder
    {
        return DB::table('hse_daily_reports')->where('project_id', $project->id)->select('id');
    }

    /** Lowering and joint photos of the project's jalur records. */
    private function jalurPhotos(Project $project): Builder
    {
        return DB::table('photo_approvals')->where(fn (Builder $q) => $q
            ->where(fn (Builder $l) => $l
                ->where('module_name', 'jalur_lowering')
                ->whereIn('module_record_id', DB::table('jalur_lowering_data')
                    ->whereIn('line_number_id', $this->lineNumberIds($project))->select('id')))
            ->orWhere(fn (Builder $j) => $j
                ->where('module_name', 'jalur_joint')
                ->whereIn('module_record_id', DB::table('jalur_joint_data')
                    ->whereIn('cluster_id', $this->clusterIds($project))->select('id'))));
    }
}
