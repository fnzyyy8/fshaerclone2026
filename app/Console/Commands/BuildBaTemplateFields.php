<?php

namespace App\Console\Commands;

use App\Models\BaTemplate;
use App\Services\BaTemplateService;
use Illuminate\Console\Command;

/**
 * Makes the base PDF and placeholder positions (offline BA preview on the phone) of templates
 * uploaded before that existed, or whose first try failed.
 */
class BuildBaTemplateFields extends Command
{
    protected $signature = 'ba-templates:build-fields {--missing : Hanya template yang belum punya posisi penanda}';

    protected $description = 'Buat PDF dasar dan posisi penanda template BA untuk pratinjau offline di HP';

    public function handle(BaTemplateService $templates): int
    {
        $ok = 0;
        $failed = 0;
        BaTemplate::query()
            ->when($this->option('missing'), fn ($q) => $q->whereNull('fields'))
            ->orderBy('id')
            ->each(function (BaTemplate $template) use ($templates, &$ok, &$failed) {
                if ($templates->buildFields($template)) {
                    $ok++;
                } else {
                    $failed++;
                    $this->warn("Gagal: template #{$template->id} ({$template->ba_type}).");
                }
            });

        $this->info("Selesai: {$ok} berhasil, {$failed} gagal.");

        return self::SUCCESS;
    }
}
