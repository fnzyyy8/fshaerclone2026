<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\ProjectStorageService;
use Illuminate\Console\Command;

/** Nightly: storage used by each project (files + database estimate), shown on the Projects page. */
class MeasureProjectStorageCommand extends Command
{
    protected $signature = 'projects:measure-storage {--project= : Only this project id}';

    protected $description = 'Measure the storage (files + database) each project uses';

    public function handle(ProjectStorageService $storage): int
    {
        if ($id = $this->option('project')) {
            $usage = $storage->measure(Project::findOrFail($id));
            $this->info("Project {$id}: ".number_format($usage->total_bytes).' bytes');

            return self::SUCCESS;
        }

        $this->info('Projects measured: '.$storage->measureAll());

        return self::SUCCESS;
    }
}
