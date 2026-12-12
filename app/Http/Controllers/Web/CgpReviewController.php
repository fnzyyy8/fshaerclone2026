<?php

namespace App\Http\Controllers\Web;

use App\Services\PhotoApprovalService;
use App\Services\Review\CgpCustomerReviewService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** CGP review: customer list (SK, SR, Gas In) as a Vue page. Photo review stays in CgpApprovalController. */
class CgpReviewController extends ReviewCustomerController
{
    protected const REVIEWER = 'cgp';

    protected const TITLE = 'CGP Review';

    protected const SUBTITLE = 'Calon pelanggan yang sudah disetujui tracer, urut dari yang siap review CGP';

    protected const STATUSES = [
        'sk_ready' => 'SK Siap Review',
        'sr_ready' => 'SR Siap Review',
        'gas_in_ready' => 'Gas In Siap Review',
    ];

    public function __construct(PhotoApprovalService $photoApprovals, private readonly CgpCustomerReviewService $customers)
    {
        parent::__construct($photoApprovals);
    }

    protected function load(array $filters): LengthAwarePaginator
    {
        return $this->customers->paginate($filters);
    }
}
