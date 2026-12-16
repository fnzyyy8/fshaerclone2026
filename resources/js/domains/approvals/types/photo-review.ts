// Photo review of one customer by the tracer or the CGP: props of approvals/PhotoReview.vue,
// built by App\Services\Review\PhotoReviewPageService.

export type Reviewer = 'tracer' | 'cgp';

export type ModuleKey = 'sk' | 'sr' | 'gas_in';

export interface ReviewUrls {
    approve_photo: string | null;
    approve_module: string | null;
    reject_module: string | null;
    approve_ba: string | null;
    revert_ba: string | null;
    revert_photo: string | null;
    /** Only for admin / super_admin on the tracer page. */
    replace_photo: string | null;
}

export interface PhotoReviewInfo {
    reviewer: Reviewer;
    title: string;
    list_url: string;
    urls: ReviewUrls;
}

export interface PhotoReviewCustomer {
    reff_id_pelanggan: string;
    nama_pelanggan: string | null;
    alamat: string | null;
    no_telepon: string | null;
    kelurahan: string | null;
    padukuhan: string | null;
    tanggal_registrasi: string | null;
    status: string | null;
    progress_status: string | null;
}

export type ProgressState = 'approved' | 'ready' | 'available' | 'in_progress' | 'waiting' | 'locked' | 'none';

export interface ProgressStep {
    key: ModuleKey;
    label: string;
    state: ProgressState;
    text: string;
}

export interface SlotCompletion {
    key: ModuleKey;
    label: string;
    percentage: number;
    is_complete: boolean;
    total_slots: number;
    required_slots: number;
    uploaded_slots: number;
    approved_slots: number;
    missing_required: string[];
    slots: { label: string; required: boolean; state: 'missing' | 'cgp' | 'tracer' | 'draft' | 'process' }[];
}

/** One review step (tracer or CGP) of a photo. Dates are "d/m/Y H:i". */
export interface PhotoDecision {
    approved_at: string | null;
    rejected_at: string | null;
    user: string | null;
    notes: string | null;
}

export interface ReviewPhoto {
    /** null for a slot without a photo (placeholder). */
    id: number | null;
    module: ModuleKey;
    field: string;
    label: string;
    required: boolean;
    placeholder: boolean;
    url: string | null;
    /** Small copy for the card; the photo itself when it has none (older photos, PDFs). */
    thumb_url: string | null;
    is_pdf: boolean;
    status: string | null;
    tracer: PhotoDecision;
    cgp: PhotoDecision;
    /** The field officer uploaded again after the tracer rejected it. */
    updated_after_rejection: boolean;
    can_review: boolean;
    /** Tracer: rejected and not uploaded again yet. */
    waiting_reupload: boolean;
    /** Tracer: missing required photo, the module can be rejected from it. */
    can_reject_module: boolean;
    can_revert: boolean;
    can_replace: boolean;
}

/** BaReviewService::getReviewsByModuleForCustomer() row. */
export interface BaReviewItem {
    id: number | null;
    ba_type: string;
    module: ModuleKey;
    label: string;
    short_label: string;
    is_generated: boolean;
    can_preview_and_sign: boolean;
    blocked_reason: string | null;
    review_status: string;
    status_label: string;
    preview_url: string;
    customer_signed: boolean;
    customer_signed_at: string | null;
    is_officer_signable: boolean;
    officer_function_label: string | null;
    officer_signed: boolean;
    officer_signer_name: string | null;
    /** Set while the customer or the field officer has not signed: the tracer cannot approve yet. */
    approve_block_reason: string | null;
    tracer_approved_at?: string | null;
    tracer_rejected_at?: string | null;
    tracer_user_name?: string | null;
    tracer_notes?: string | null;
    cgp_approved_at?: string | null;
    cgp_rejected_at?: string | null;
    cgp_user_name?: string | null;
    cgp_notes?: string | null;
}

export interface ModuleInfo {
    created_by: string | null;
    created_by_role: string | null;
    date_label: string;
    date: string | null;
    date_relative: string | null;
    status: string | null;
    created_at: string | null;
    created_at_relative: string | null;
}

export interface ModuleMaterials {
    items: { label: string; value: number; unit: string }[];
    pipe_total: number | null;
}

export interface ReviewModule {
    key: ModuleKey;
    label: string;
    title: string;
    subtitle: string | null;
    photos_title: string | null;
    available: boolean;
    badge: { text: string; color: string } | null;
    can_approve_all: boolean;
    ba_reviews: BaReviewItem[];
    info: ModuleInfo | null;
    materials: ModuleMaterials | null;
    photos: ReviewPhoto[];
    empty_text: string;
}
