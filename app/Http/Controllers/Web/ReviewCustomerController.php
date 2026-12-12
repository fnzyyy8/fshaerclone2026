<?php

namespace App\Http\Controllers\Web;

use App\Http\Resources\Review\ReviewCustomerResource;
use App\Services\PhotoApprovalService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;

/**
 * Customer list of a review stage (tracer or CGP) as the shared Vue page
 * approvals/ReviewCustomers. A child names the stage, its status filter and how to load
 * the customers.
 */
abstract class ReviewCustomerController extends WebController
{
    /** 'tracer' or 'cgp': the route prefix approvals.{reviewer}. and the stats role. */
    protected const REVIEWER = '';

    protected const TITLE = '';

    protected const SUBTITLE = '';

    /** @var array<string, string> status filter value => label */
    protected const STATUSES = [];

    /** Whether the page shows the field date filter (date_from / date_to / date_module). */
    protected const DATE_FILTER = false;

    public function __construct(private readonly PhotoApprovalService $photoApprovals) {}

    /** @param array<string, string> $filters */
    abstract protected function load(array $filters): LengthAwarePaginator;

    public function customers(Request $request): InertiaResponse
    {
        $filters = $this->filters($request);

        $customers = $this->load($filters)
            ->through(fn (Model $customer) => new ReviewCustomerResource($customer, static::REVIEWER)->resolve());

        return $this->render('approvals/ReviewCustomers', [
            'review' => [
                'reviewer' => static::REVIEWER,
                'title' => static::TITLE,
                'subtitle' => static::SUBTITLE,
                'index_url' => route('approvals.'.static::REVIEWER.'.customers'),
                'dashboard_url' => route('approvals.'.static::REVIEWER.'.index'),
                'date_filter' => static::DATE_FILTER,
            ],
            'customers' => $customers,
            'stats' => $this->photoApprovals->getDashboardStats(static::REVIEWER),
            'statuses' => collect(static::STATUSES)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values(),
            'filters' => $filters,
        ]);
    }

    /**
     * Unknown values are dropped instead of failing validation, so old links still open.
     *
     * @return array{search: string, status: string, date_from: string, date_to: string, date_module: string}
     */
    private function filters(Request $request): array
    {
        $date = fn (string $key) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : '';
        $status = (string) $request->query('status');
        $module = (string) $request->query('date_module');

        return [
            'search' => mb_substr(trim((string) $request->query('search')), 0, 100),
            'status' => array_key_exists($status, static::STATUSES) ? $status : '',
            'date_from' => static::DATE_FILTER ? $date('date_from') : '',
            'date_to' => static::DATE_FILTER ? $date('date_to') : '',
            // "" = every module (the service calls it "all").
            'date_module' => static::DATE_FILTER && in_array($module, ['sk', 'sr', 'gas_in'], true) ? $module : '',
        ];
    }
}
