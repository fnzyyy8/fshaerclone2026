<?php

namespace App\Jobs;

use App\Services\FolderOrganizationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Moves the CGP-approved photos of a customer module (SK / SR / Gas In) into their organized
 * folder (FolderOrganizationService), off the approval request so CGP does not wait for it.
 * Jobs run one after another on the queue worker, so a Drive send queued around the same
 * approval (SendCustomerToDrive) never reads a photo while it is being moved.
 */
class OrganizeApprovedPhotos implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly string $reffId,
        public readonly string $module,
    ) {}

    public function handle(FolderOrganizationService $folders): void
    {
        try {
            Log::info('Photo organization completed', $folders->organizePhotosAfterCgpApproval($this->reffId, $this->module));
        } catch (\Throwable $e) {
            // The approval already counts; a photo left in place is still served from there.
            Log::warning('Photo organization failed but approval succeeded', [
                'reff_id' => $this->reffId,
                'module' => $this->module,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
