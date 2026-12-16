<?php

namespace App\Jobs;

use App\Models\BaTemplate;
use App\Services\BaTemplateService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Builds the base PDF and placeholder positions (offline BA preview) of an uploaded template on
 * the queue, so a slow or failing second conversion never fails the upload itself.
 */
class BuildBaTemplateFieldsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public readonly int $templateId) {}

    public function handle(BaTemplateService $templates): void
    {
        $template = BaTemplate::find($this->templateId);
        if ($template) {
            $templates->buildFields($template);
        }
    }
}
