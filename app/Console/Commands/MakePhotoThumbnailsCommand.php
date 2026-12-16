<?php

namespace App\Console\Commands;

use App\Models\PhotoApproval;
use App\Services\PhotoThumbnailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * One-off backfill: thumbnails for the SK / SR / Gas In photos uploaded before thumbnails
 * existed (new uploads get one in FileUploadService). Safe to run again: a photo that already
 * has a thumbnail is skipped unless --force.
 */
class MakePhotoThumbnailsCommand extends Command
{
    protected $signature = 'photos:thumbnails
        {--module=* : Only these modules (sk, sr, gas_in); default all three}
        {--force : Remake thumbnails that already exist}';

    protected $description = 'Make the small thumbnails of the SK / SR / Gas In photos that have none';

    public function handle(PhotoThumbnailService $thumbnails): int
    {
        $modules = $this->option('module') ?: PhotoThumbnailService::MODULES;
        $force = (bool) $this->option('force');
        $counts = ['made' => 0, 'skipped' => 0, 'failed' => 0];

        $query = PhotoApproval::withoutGlobalScopes()
            ->whereIn('module_name', $modules)
            ->where(fn ($q) => $q->whereNull('storage_disk')->orWhere('storage_disk', 'public'))
            ->whereNotNull('storage_path')
            ->where('storage_path', '!=', '');

        $bar = $this->output->createProgressBar((clone $query)->count());

        $query->select(['id', 'storage_path'])->chunkById(200, function ($photos) use ($thumbnails, $force, &$counts, $bar) {
            foreach ($photos as $photo) {
                $bar->advance();
                $thumbPath = PhotoThumbnailService::pathFor($photo->storage_path);
                if ($thumbPath === null || (! $force && Storage::disk('public')->exists($thumbPath))) {
                    $counts['skipped']++;

                    continue;
                }
                $thumbnails->make($photo->storage_path) !== null ? $counts['made']++ : $counts['failed']++;
            }
        });

        $bar->finish();
        $this->newLine();
        $this->info("Thumbnails made: {$counts['made']}, skipped: {$counts['skipped']}, failed or missing file: {$counts['failed']}");

        return self::SUCCESS;
    }
}
