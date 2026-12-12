<?php

namespace App\Http\Controllers\Web;

use App\Services\PhotoApprovalService;
use App\Services\Review\TracerCustomerReviewService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Tracer review: customer list (SK, SR, Gas In) as a Vue page. Photo review stays in TracerApprovalController. */
class TracerReviewController extends ReviewCustomerController
{
    protected const REVIEWER = 'tracer';

    protected const TITLE = 'Tracer Review';

    protected const SUBTITLE = 'Calon pelanggan dengan foto SK, SR, dan Gas In untuk direview tracer';

    protected const STATUSES = [
        'sk_pending' => 'SK Pending',
        'sr_pending' => 'SR Pending',
        'gas_in_pending' => 'Gas In Pending',
        'rejected' => 'Ada Penolakan',
    ];

    protected const DATE_FILTER = true;

    public function __construct(PhotoApprovalService $photoApprovals, private readonly TracerCustomerReviewService $customers)
    {
        parent::__construct($photoApprovals);
    }

    protected function load(array $filters): LengthAwarePaginator
    {
        return $this->customers->paginate([...$filters, 'date_module' => $filters['date_module'] ?: 'all']);
    }
}
