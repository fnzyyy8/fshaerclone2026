// Tracer / CGP customer review list: props of approvals/ReviewCustomers.vue, sent by
// Web/ReviewCustomerController with ReviewCustomerResource rows.

export type ReviewState = 'none' | 'ready' | 'in_progress' | 'waiting' | 'approved' | 'rejected';

export interface ReviewRejection {
    label: string;
    user_name: string;
    rejected_at: string | null;
    notes: string | null;
}

export interface ReviewModule {
    key: 'sk' | 'sr' | 'gas_in';
    label: string;
    state: ReviewState;
    text: string;
    rejected_count: number;
    /** CGP rejections of the latest photos; empty on the tracer list. */
    rejections: ReviewRejection[];
}

export interface ReviewCustomer {
    reff_id_pelanggan: string;
    nama_pelanggan: string | null;
    alamat: string | null;
    modules: ReviewModule[];
    review_url: string;
}

export interface ReviewInfo {
    reviewer: 'tracer' | 'cgp';
    title: string;
    subtitle: string;
    index_url: string;
    dashboard_url: string;
    date_filter: boolean;
}

interface ModuleCounts {
    total: number;
    sk: number;
    sr: number;
    gas_in: number;
}

/** PhotoApprovalService::getDashboardStats(). */
export interface ReviewStats {
    customers_ready: ModuleCounts;
    photos_ready: ModuleCounts;
    approved: { total: number; today: number };
    rejected: { total: number; today: number; tracer_rejected: number; cgp_rejected: number };
}

export interface ReviewFilters {
    [key: string]: string | null;
    search: string;
    status: string;
    date_from: string | null;
    date_to: string | null;
    date_module: string;
}
