<?php

namespace App\Services\Review;

use App\Models\BaReview;
use App\Models\CalonPelanggan;
use App\Models\PhotoApproval;
use App\Services\BaReviewService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * Customers in the CGP review list, sorted by what needs CGP first, and the review state
 * of their SK, SR and Gas In. Moved unchanged from CgpApprovalController; the photo
 * review page still calls cgpStatus().
 */
class CgpCustomerReviewService
{
    /**
     * @param  array{search: string, status: string}  $filters
     */
    public function paginate(array $filters, int $perPage = 15): LengthAwarePaginatorContract
    {
        // CGP hanya review yang sudah di-approve tracer
        $query = CalonPelanggan::with(['skData', 'srData', 'gasInData']);

        // Filter berdasarkan status
        $status = $filters['status'];

        if ($status === 'sk_ready') {
            // SK photos or generated BAs that need CGP attention
            $query->where(function ($outer) {
                $outer->whereHas('photoApprovals', function ($q) {
                    $q->where('module_name', 'sk')
                        ->whereIn('photo_status', ['cgp_pending', 'cgp_approved', 'cgp_rejected', 'tracer_pending', 'tracer_approved']);
                })->orWhereHas('baReviews', function ($q) {
                    $q->where('module_name', 'sk')
                        ->whereIn('review_status', [BaReview::STATUS_CGP_PENDING, BaReview::STATUS_CGP_APPROVED, BaReview::STATUS_CGP_REJECTED, BaReview::STATUS_TRACER_PENDING]);
                });
            });
        } elseif ($status === 'sr_ready') {
            // SR photos or generated BAs that need CGP attention
            $query->where(function ($outer) {
                $outer->whereHas('photoApprovals', function ($q) {
                    $q->where('module_name', 'sr')
                        ->whereIn('photo_status', ['cgp_pending', 'cgp_approved', 'cgp_rejected', 'tracer_pending', 'tracer_approved']);
                })->orWhereHas('baReviews', function ($q) {
                    $q->where('module_name', 'sr')
                        ->whereIn('review_status', [BaReview::STATUS_CGP_PENDING, BaReview::STATUS_CGP_APPROVED, BaReview::STATUS_CGP_REJECTED, BaReview::STATUS_TRACER_PENDING]);
                });
            });
        } elseif ($status === 'gas_in_ready') {
            // Gas In photos or generated BAs that need CGP attention
            $query->where(function ($outer) {
                $outer->whereHas('photoApprovals', function ($q) {
                    $q->where('module_name', 'gas_in')
                        ->whereIn('photo_status', ['cgp_pending', 'cgp_approved', 'cgp_rejected', 'tracer_pending', 'tracer_approved']);
                })->orWhereHas('baReviews', function ($q) {
                    $q->where('module_name', 'gas_in')
                        ->whereIn('review_status', [BaReview::STATUS_CGP_PENDING, BaReview::STATUS_CGP_APPROVED, BaReview::STATUS_CGP_REJECTED, BaReview::STATUS_TRACER_PENDING]);
                });
            });
        } else {
            // Default: show all customers with photos or generated BAs in CGP workflow
            $query->where(function ($outer) {
                $outer->whereHas('photoApprovals', function ($q) {
                    $q->whereIn('photo_status', ['cgp_pending', 'cgp_approved', 'cgp_rejected', 'tracer_approved']);
                })->orWhereHas('baReviews', function ($q) {
                    $q->whereIn('review_status', [BaReview::STATUS_CGP_PENDING, BaReview::STATUS_CGP_APPROVED, BaReview::STATUS_CGP_REJECTED]);
                });
            });
        }

        // Search - apply search filter
        if ($filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('reff_id_pelanggan', 'like', "%{$search}%")
                    ->orWhere('nama_pelanggan', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%");
            });
        }

        // All matching customers: the priority sort below needs every status first.
        $allCustomers = $query->get();

        // Add CGP status and relevant dates for each customer
        $allCustomers->transform(function ($customer) {
            $customer->cgp_status = $this->cgpStatus($customer);

            // Get module-specific dates for sorting
            $customer->tanggal_instalasi = $customer->skData?->tanggal_instalasi;
            $customer->tanggal_pemasangan = $customer->srData?->tanggal_pemasangan;
            $customer->tanggal_gas_in = $customer->gasInData?->tanggal_gas_in;

            // Debug: Add priority score to customer object for visibility
            $customer->priority_score = $this->priorityScore($customer->cgp_status);

            return $customer;
        });

        // Sort by priority first, then by module-specific date (chain sorting)
        $sorted = $allCustomers->sort(function ($a, $b) {
            // First priority: compare priority scores (lower score = higher priority)
            $priorityA = $this->priorityScore($a->cgp_status);
            $priorityB = $this->priorityScore($b->cgp_status);

            if ($priorityA !== $priorityB) {
                return $priorityA <=> $priorityB; // ASC: lower score first
            }

            // Same priority: compare by module-specific date (older first - FIFO)
            // Priority 1 (SK Ready) -> use tanggal_instalasi
            // Priority 2 (SR Ready) -> use tanggal_pemasangan
            // Priority 3 (Gas In Ready) -> use tanggal_gas_in
            // Others -> use fallback date

            $dateA = null;
            $dateB = null;

            if ($priorityA === 1) { // SK Ready
                $dateA = $a->tanggal_instalasi;
                $dateB = $b->tanggal_instalasi;
            } elseif ($priorityA === 2) { // SR Ready
                $dateA = $a->tanggal_pemasangan;
                $dateB = $b->tanggal_pemasangan;
            } elseif ($priorityA === 3) { // Gas In Ready
                $dateA = $a->tanggal_gas_in;
                $dateB = $b->tanggal_gas_in;
            }

            // Convert to string for comparison, use fallback if null
            $timeA = $dateA ? $dateA->format('Y-m-d H:i:s') : '9999-12-31 23:59:59';
            $timeB = $dateB ? $dateB->format('Y-m-d H:i:s') : '9999-12-31 23:59:59';

            return $timeA <=> $timeB; // ASC: older time first (FIFO - First In, First Out)
        })->values();

        $page = Paginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            $sorted->forPage($page, $perPage)->values(),
            $sorted->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()],
        );
    }

    public function cgpStatus($customer): array
    {
        // Helper function to get latest photos per field_name for a module
        $getLatestPhotos = function ($module) use ($customer) {
            return PhotoApproval::where('reff_id_pelanggan', $customer->reff_id_pelanggan)
                ->where('module_name', $module)
                ->with('cgpUser') // Load CGP user for rejection info
                ->get()
                ->groupBy('photo_field_name')
                ->map(function ($photos) {
                    // Get the latest photo (highest id) for each field
                    return $photos->sortByDesc('id')->first();
                });
        };

        // Get latest photos for each module
        $skLatestPhotos = $getLatestPhotos('sk');
        $srLatestPhotos = $getLatestPhotos('sr');
        $gasInLatestPhotos = $getLatestPhotos('gas_in');

        // Get generated BA reviews for each module
        $allBaReviews = BaReviewService::tableExists()
            ? BaReview::where('reff_id_pelanggan', $customer->reff_id_pelanggan)->get()
            : collect();
        $skBaReviews = $allBaReviews->where('module_name', 'sk');
        $srBaReviews = $allBaReviews->where('module_name', 'sr');
        $gasInBaReviews = $allBaReviews->where('module_name', 'gas_in');

        // Count cgp_approved photos (only from latest records)
        $skCgpApprovedCount = $skLatestPhotos->where('photo_status', 'cgp_approved')->count();
        $srCgpApprovedCount = $srLatestPhotos->where('photo_status', 'cgp_approved')->count();
        $gasInCgpApprovedCount = $gasInLatestPhotos->where('photo_status', 'cgp_approved')->count();

        // Check if all generated BAs for each module are CGP approved
        $skBaAllCgpApproved = $skBaReviews->every(fn (BaReview $r) => $r->review_status === BaReview::STATUS_CGP_APPROVED);
        $srBaAllCgpApproved = $srBaReviews->every(fn (BaReview $r) => $r->review_status === BaReview::STATUS_CGP_APPROVED);
        $gasInBaAllCgpApproved = $gasInBaReviews->every(fn (BaReview $r) => $r->review_status === BaReview::STATUS_CGP_APPROVED);

        // Check for photos or generated BAs ready for CGP review
        $skHasReadyPhotos = $skLatestPhotos->whereIn('photo_status', ['tracer_approved', 'cgp_pending'])->isNotEmpty()
            || $skBaReviews->where('review_status', BaReview::STATUS_CGP_PENDING)->isNotEmpty();
        $srHasReadyPhotos = $srLatestPhotos->whereIn('photo_status', ['tracer_approved', 'cgp_pending'])->isNotEmpty()
            || $srBaReviews->where('review_status', BaReview::STATUS_CGP_PENDING)->isNotEmpty();
        $gasInHasReadyPhotos = $gasInLatestPhotos->whereIn('photo_status', ['tracer_approved', 'cgp_pending'])->isNotEmpty()
            || $gasInBaReviews->where('review_status', BaReview::STATUS_CGP_PENDING)->isNotEmpty();

        // Check for photos or generated BAs that have been reviewed by CGP
        $skHasReviewedPhotos = $skLatestPhotos->whereIn('photo_status', ['cgp_approved', 'cgp_rejected'])->isNotEmpty()
            || $skBaReviews->whereIn('review_status', [BaReview::STATUS_CGP_APPROVED, BaReview::STATUS_CGP_REJECTED])->isNotEmpty();
        $srHasReviewedPhotos = $srLatestPhotos->whereIn('photo_status', ['cgp_approved', 'cgp_rejected'])->isNotEmpty()
            || $srBaReviews->whereIn('review_status', [BaReview::STATUS_CGP_APPROVED, BaReview::STATUS_CGP_REJECTED])->isNotEmpty();
        $gasInHasReviewedPhotos = $gasInLatestPhotos->whereIn('photo_status', ['cgp_approved', 'cgp_rejected'])->isNotEmpty()
            || $gasInBaReviews->whereIn('review_status', [BaReview::STATUS_CGP_APPROVED, BaReview::STATUS_CGP_REJECTED])->isNotEmpty();

        // Check for photos or generated BAs waiting for tracer approval
        $skWaitingTracer = $skLatestPhotos->whereIn('photo_status', ['tracer_pending', 'tracer_rejected'])->isNotEmpty()
            || $skBaReviews->whereIn('review_status', [BaReview::STATUS_TRACER_PENDING, BaReview::STATUS_TRACER_REJECTED])->isNotEmpty();
        $srWaitingTracer = $srLatestPhotos->whereIn('photo_status', ['tracer_pending', 'tracer_rejected'])->isNotEmpty()
            || $srBaReviews->whereIn('review_status', [BaReview::STATUS_TRACER_PENDING, BaReview::STATUS_TRACER_REJECTED])->isNotEmpty();
        $gasInWaitingTracer = $gasInLatestPhotos->whereIn('photo_status', ['tracer_pending', 'tracer_rejected'])->isNotEmpty()
            || $gasInBaReviews->whereIn('review_status', [BaReview::STATUS_TRACER_PENDING, BaReview::STATUS_TRACER_REJECTED])->isNotEmpty();

        $skCompleted = $skCgpApprovedCount >= 4 && $skBaAllCgpApproved; // SK requires 4 photos + all generated BAs
        $srCompleted = $srCgpApprovedCount >= 6 && $srBaAllCgpApproved; // SR requires 6 photos + all generated BAs
        $gasInCompleted = $gasInCgpApprovedCount >= 3 && $gasInBaAllCgpApproved; // Gas In requires 3 photos + all generated BAs

        // READY: Has photos ready to approve/reject AND not completed
        $skReady = $skHasReadyPhotos && ! $skCompleted;
        $srReady = $srHasReadyPhotos && ! $srCompleted;
        $gasInReady = $gasInHasReadyPhotos && ! $gasInCompleted;

        // IN PROGRESS: Has reviewed photos OR waiting for tracer, but NO ready photos AND not completed
        $skInProgress = ($skHasReviewedPhotos || $skWaitingTracer) && ! $skHasReadyPhotos && ! $skCompleted;
        $srInProgress = ($srHasReviewedPhotos || $srWaitingTracer) && ! $srHasReadyPhotos && ! $srCompleted;
        $gasInInProgress = ($gasInHasReviewedPhotos || $gasInWaitingTracer) && ! $gasInHasReadyPhotos && ! $gasInCompleted;

        // Get rejection info for each module
        $skRejections = $this->rejectionInfo($skLatestPhotos);
        $srRejections = $this->rejectionInfo($srLatestPhotos);
        $gasInRejections = $this->rejectionInfo($gasInLatestPhotos);

        return [
            // Ready statuses (has photos ready to approve/reject)
            'sk_ready' => $skReady,
            'sr_ready' => $srReady,
            'gas_in_ready' => $gasInReady,

            // In progress statuses (has reviewed/waiting photos, but no ready photos)
            'sk_in_progress' => $skInProgress,
            'sr_in_progress' => $srInProgress,
            'gas_in_in_progress' => $gasInInProgress,

            // Waiting tracer statuses (has tracer_pending/rejected)
            'sk_waiting_tracer' => $skWaitingTracer,
            'sr_waiting_tracer' => $srWaitingTracer,
            'gas_in_waiting_tracer' => $gasInWaitingTracer,

            // Completed statuses
            'sk_completed' => $skCompleted,
            'sr_completed' => $srCompleted,
            'gas_in_completed' => $gasInCompleted,

            // Rejection info
            'sk_rejections' => $skRejections,
            'sr_rejections' => $srRejections,
            'gas_in_rejections' => $gasInRejections,
        ];
    }

    /**
     * Get priority score for sorting customers
     * Lower score = higher priority (appears at top)
     */
    private function priorityScore(array $cgpStatus): int
    {
        // Priority 1: SK Ready (highest priority - needs immediate action)
        if ($cgpStatus['sk_ready'] ?? false) {
            return 1;
        }

        // Priority 2: SR Ready (ready after SK complete)
        if ($cgpStatus['sr_ready'] ?? false) {
            return 2;
        }

        // Priority 3: Gas In Ready (ready after SR complete)
        if ($cgpStatus['gas_in_ready'] ?? false) {
            return 3;
        }

        // Priority 4: In Progress (partially reviewed, needs follow-up)
        if (
            ($cgpStatus['sk_in_progress'] ?? false) ||
            ($cgpStatus['sr_in_progress'] ?? false) ||
            ($cgpStatus['gas_in_in_progress'] ?? false)
        ) {
            return 4;
        }

        // Priority 5: Completed or Waiting Tracer (lowest priority)
        return 5;
    }

    private function rejectionInfo($latestPhotos): array
    {
        // Filter only rejected photos
        $rejectedPhotos = $latestPhotos->where('photo_status', 'cgp_rejected');

        if ($rejectedPhotos->isEmpty()) {
            return [
                'has_rejections' => false,
                'count' => 0,
                'rejections' => [],
            ];
        }

        // Group rejections by user and collect details
        $rejectionsByUser = [];
        $allRejections = [];

        foreach ($rejectedPhotos as $photo) {
            $cgpUserId = $photo->cgp_user_id;
            $cgpUserName = $photo->cgpUser?->name ?? 'Unknown User';

            // Initialize user entry if not exists
            if (! isset($rejectionsByUser[$cgpUserId])) {
                $rejectionsByUser[$cgpUserId] = [
                    'user_id' => $cgpUserId,
                    'user_name' => $cgpUserName,
                    'count' => 0,
                    'photos' => [],
                ];
            }

            // Add photo details
            $photoLabel = $this->photoLabel($photo->photo_field_name, $photo->module_name);
            $rejectionsByUser[$cgpUserId]['count']++;
            $rejectionsByUser[$cgpUserId]['photos'][] = [
                'field_name' => $photo->photo_field_name,
                'label' => $photoLabel,
                'notes' => $photo->cgp_notes,
                'rejected_at' => $photo->cgp_rejected_at?->format('d/m/Y H:i'),
            ];

            $allRejections[] = [
                'user_name' => $cgpUserName,
                'field_name' => $photo->photo_field_name,
                'label' => $photoLabel,
                'notes' => $photo->cgp_notes,
                'rejected_at' => $photo->cgp_rejected_at?->format('d/m/Y H:i'),
            ];
        }

        return [
            'has_rejections' => true,
            'count' => $rejectedPhotos->count(),
            'by_user' => array_values($rejectionsByUser),
            'all' => $allRejections,
        ];
    }

    private function photoLabel(string $fieldName, string $module): string
    {
        $module = strtoupper($module);
        $config = config("aergas_photos.modules.{$module}.slots.{$fieldName}");

        return $config['label'] ?? ucwords(str_replace('_', ' ', $fieldName));
    }
}
