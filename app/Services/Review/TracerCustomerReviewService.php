<?php

namespace App\Services\Review;

use App\Models\BaReview;
use App\Models\CalonPelanggan;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

/**
 * Customers in the tracer review list and the review state of their SK, SR and Gas In.
 * Moved unchanged from TracerApprovalController; the photo review page still calls
 * sequentialStatus().
 */
class TracerCustomerReviewService
{
    /**
     * @param  array{search: string, status: string, date_from: string, date_to: string, date_module: string}  $filters
     */
    public function paginate(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = CalonPelanggan::with(['skData', 'srData', 'gasInData', 'photoApprovals', 'baReviews']);

        // Filter berdasarkan tanggal lapangan
        $dateFrom = $filters['date_from'];
        $dateTo = $filters['date_to'];
        $dateModule = $filters['date_module']; // all, sk, sr, gas_in

        if ($dateFrom && $dateTo) {
            $this->applyDateFilter($query, $dateFrom, $dateTo, $dateModule);
        }

        // Filter berdasarkan status
        $status = $filters['status'];

        if ($status === 'sk_pending') {
            // Customers with SK photos pending tracer approval OR SK data without photos
            $query->where(function ($q) {
                $q->whereHas('photoApprovals', function ($photoQ) {
                    $photoQ->where('module_name', 'sk')
                        ->where('photo_status', 'tracer_pending');
                })->orWhereHas('skData');
            });
        } elseif ($status === 'sr_pending') {
            // SR Pending: SK must be completed (cgp_review or completed) AND SR has pending photos
            $query->whereHas('skData', function ($skQ) {
                // SK harus sudah di-approve tracer (minimal cgp_review)
                $skQ->whereIn('module_status', ['cgp_review', 'completed']);
            })->where(function ($q) {
                // DAN SR ada foto pending atau ada data SR
                $q->whereHas('photoApprovals', function ($photoQ) {
                    $photoQ->where('module_name', 'sr')
                        ->where('photo_status', 'tracer_pending');
                })->orWhereHas('srData');
            });
        } elseif ($status === 'gas_in_pending') {
            // Gas In Pending: SK AND SR must be completed AND Gas In has pending photos
            $query->whereHas('skData', function ($skQ) {
                // SK harus sudah di-approve tracer (minimal cgp_review)
                $skQ->whereIn('module_status', ['cgp_review', 'completed']);
            })->whereHas('srData', function ($srQ) {
                // SR harus sudah di-approve tracer (minimal cgp_review)
                $srQ->whereIn('module_status', ['cgp_review', 'completed']);
            })->where(function ($q) {
                // DAN Gas In ada foto pending atau ada data Gas In
                $q->whereHas('photoApprovals', function ($photoQ) {
                    $photoQ->where('module_name', 'gas_in')
                        ->where('photo_status', 'tracer_pending');
                })->orWhereHas('gasInData');
            });
        } elseif ($status === 'rejected') {
            // Customers with any photos or generated BAs rejected by tracer or cgp
            $query->where(function ($q) {
                $q->whereHas('photoApprovals', function ($photoQ) {
                    $photoQ->whereIn('photo_status', ['tracer_rejected', 'cgp_rejected']);
                })->orWhereHas('baReviews', function ($baQ) {
                    $baQ->whereIn('review_status', [BaReview::STATUS_TRACER_REJECTED, BaReview::STATUS_CGP_REJECTED]);
                });
            });
        } else {
            // Default: show customers that have photos/BA pending tracer approval OR have any module data
            $query->where(function ($q) {
                $q->whereHas('photoApprovals', function ($photoQ) {
                    $photoQ->where('photo_status', 'tracer_pending');
                })->orWhereHas('baReviews', function ($baQ) {
                    $baQ->where('review_status', BaReview::STATUS_TRACER_PENDING);
                })->orWhereHas('skData')
                    ->orWhereHas('srData')
                    ->orWhereHas('gasInData');
            });
        }

        // Search
        if ($filters['search'] !== '') {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('reff_id_pelanggan', 'like', "%{$search}%")
                    ->orWhere('nama_pelanggan', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%");
            });
        }

        $customers = $query->orderBy('created_at', 'desc')->paginate($perPage)->withQueryString();

        foreach ($customers->items() as $customer) {
            $customer->setAttribute('sequential_status', $this->sequentialStatus($customer));
        }

        return $customers;
    }

    public function sequentialStatus($customer): array
    {
        $status = [
            'current_step' => 'parallel',
            'sk_completed' => false,
            'sk_locked' => false,
            'sk_rejected' => false,
            'sr_available' => true, // Always available in parallel
            'sr_completed' => false,
            'sr_locked' => false, // Never locked
            'sr_rejected' => false,
            'gas_in_available' => true, // Always available in parallel
            'gas_in_completed' => false,
            'gas_in_locked' => false, // Never locked
            'gas_in_rejected' => false,
        ];

        try {
            // Check SK photos - use module status from database
            $skData = $customer->skData;
            if ($skData) {
                $status['sk_rejected'] = $skData->module_status === 'rejected';
                // SK completed only if module_status is cgp_review or completed
                if (in_array($skData->module_status, ['cgp_review', 'completed'])) {
                    $status['sk_completed'] = true;
                }
            }

            // Check SR photos - Independent
            $srData = $customer->srData;
            if ($srData) {
                $status['sr_rejected'] = $srData->module_status === 'rejected';
                // SR completed only if module_status is cgp_review or completed
                if (in_array($srData->module_status, ['cgp_review', 'completed'])) {
                    $status['sr_completed'] = true;
                }
            }

            // Check Gas In photos - Independent
            $gasInData = $customer->gasInData;
            if ($gasInData) {
                $status['gas_in_rejected'] = $gasInData->module_status === 'rejected';
                // Gas In completed only if module_status is cgp_review or completed
                if (in_array($gasInData->module_status, ['cgp_review', 'completed'])) {
                    $status['gas_in_completed'] = true;
                }
            }

            // Determine if everything is completed
            if ($status['sk_completed'] && $status['sr_completed'] && $status['gas_in_completed']) {
                $status['current_step'] = 'completed';
            }

            // Add module-specific status info
            $status['modules'] = [
                'sk' => $this->moduleStatus($customer, 'sk'),
                'sr' => $this->moduleStatus($customer, 'sr'),
                'gas_in' => $this->moduleStatus($customer, 'gas_in'),
            ];
        } catch (Exception $e) {
            Log::warning('Error in getSequentialStatus', [
                'reff_id' => $customer->reff_id_pelanggan ?? 'unknown',
                'error' => $e->getMessage(),
            ]);
        }

        return $status;
    }

    private function moduleStatus($customer, $module): array
    {
        $moduleData = null;
        $hasData = false;

        switch ($module) {
            case 'sk':
                $moduleData = $customer->skData;
                break;
            case 'sr':
                $moduleData = $customer->srData;
                break;
            case 'gas_in':
                $moduleData = $customer->gasInData;
                break;
        }

        $hasData = ! is_null($moduleData);
        $photos = $customer->photoApprovals->where('module_name', $module);
        $baReviews = $customer->relationLoaded('baReviews')
            ? $customer->baReviews->where('module_name', $module)
            : collect();
        $hasPhotos = $photos->isNotEmpty() || $baReviews->isNotEmpty();

        $photoStatus = null;
        $photoCount = 0;
        $pendingCount = 0;
        $approvedCount = 0;
        $rejectedCount = 0;

        if ($hasPhotos) {
            $photoCount = $photos->count() + $baReviews->count();
            $rejectedCount = $photos->whereIn('photo_status', ['tracer_rejected', 'cgp_rejected'])->count()
                + $baReviews->whereIn('review_status', [BaReview::STATUS_TRACER_REJECTED, BaReview::STATUS_CGP_REJECTED])->count();
            $pendingCount = $photos->whereIn('photo_status', ['tracer_pending', 'cgp_pending'])->count()
                + $baReviews->whereIn('review_status', [BaReview::STATUS_TRACER_PENDING, BaReview::STATUS_CGP_PENDING])->count();
            $approvedCount = $photos->whereIn('photo_status', ['tracer_approved', 'cgp_approved'])->count()
                + $baReviews->whereIn('review_status', [BaReview::STATUS_CGP_APPROVED])->count();

            // Priority: rejected > pending > approved
            if ($rejectedCount > 0) {
                $photoStatus = 'has_rejected';
            } elseif ($pendingCount > 0) {
                $photoStatus = 'has_pending';
            } elseif ($approvedCount > 0) {
                $photoStatus = 'has_approved';
            }
        }

        return [
            'has_data' => $hasData,
            'has_photos' => $hasPhotos,
            'photo_count' => $photoCount,
            'pending_count' => $pendingCount,
            'approved_count' => $approvedCount,
            'rejected_count' => $rejectedCount,
            'photo_status' => $photoStatus,
            'status_text' => $this->moduleStatusText($hasData, $hasPhotos, $photoStatus),
        ];
    }

    private function moduleStatusText($hasData, $hasPhotos, $photoStatus): string
    {
        if (! $hasData) {
            return 'No Data';
        }

        if (! $hasPhotos) {
            return 'No Photos';
        }

        switch ($photoStatus) {
            case 'has_rejected':
                return 'Has Rejections';
            case 'has_pending':
                return 'Pending Review';
            case 'has_approved':
                return 'Approved';
            default:
                return 'Draft';
        }
    }

    /**
     * Apply date filter based on module field dates (tanggal_instalasi, tanggal_pemasangan, tanggal_gas_in)
     */
    private function applyDateFilter($query, string $dateFrom, string $dateTo, string $dateModule): void
    {
        if ($dateModule === 'all') {
            // Filter untuk semua module - customer muncul jika salah satu module ada dalam range tanggal
            $query->where(function ($q) use ($dateFrom, $dateTo) {
                // SK: tanggal_instalasi
                $q->orWhereHas('skData', function ($skQ) use ($dateFrom, $dateTo) {
                    $skQ->whereBetween('tanggal_instalasi', [$dateFrom, $dateTo]);
                })
                    // SR: tanggal_pemasangan
                    ->orWhereHas('srData', function ($srQ) use ($dateFrom, $dateTo) {
                        $srQ->whereBetween('tanggal_pemasangan', [$dateFrom, $dateTo]);
                    })
                    // Gas In: tanggal_gas_in
                    ->orWhereHas('gasInData', function ($gasInQ) use ($dateFrom, $dateTo) {
                        $gasInQ->whereBetween('tanggal_gas_in', [$dateFrom, $dateTo]);
                    });
            });
        } elseif ($dateModule === 'sk') {
            // Filter hanya SK berdasarkan tanggal_instalasi
            $query->whereHas('skData', function ($skQ) use ($dateFrom, $dateTo) {
                $skQ->whereBetween('tanggal_instalasi', [$dateFrom, $dateTo]);
            });
        } elseif ($dateModule === 'sr') {
            // Filter hanya SR berdasarkan tanggal_pemasangan
            $query->whereHas('srData', function ($srQ) use ($dateFrom, $dateTo) {
                $srQ->whereBetween('tanggal_pemasangan', [$dateFrom, $dateTo]);
            });
        } elseif ($dateModule === 'gas_in') {
            // Filter hanya Gas In berdasarkan tanggal_gas_in
            $query->whereHas('gasInData', function ($gasInQ) use ($dateFrom, $dateTo) {
                $gasInQ->whereBetween('tanggal_gas_in', [$dateFrom, $dateTo]);
            });
        }
    }
}
