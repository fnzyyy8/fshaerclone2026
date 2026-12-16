// Status of one Berita Acara signature, as BaSignatureService::getStatusForCustomer() returns it.

export type BaSignerRole = 'pelanggan' | 'petugas';

export interface BaReviewStatus {
    review_status: 'tracer_pending' | 'tracer_rejected' | 'cgp_pending' | 'cgp_rejected' | 'cgp_approved' | string;
    status_label: string;
    tracer_notes: string | null;
    cgp_notes: string | null;
}

export interface BaSignatureStatus {
    ba_type: string;
    label: string;
    short_label: string;
    module: string;
    doc_type: string;
    signed: boolean;
    can_preview_and_sign: boolean;
    blocked_reason: string | null;
    signer_name: string | null;
    signed_at: string | null;
    signed_at_formatted: string | null;
    /** Signed on the phone while reading the offline preview, not the official BA. */
    signed_on_preview?: boolean;
    signed_by: string | null;
    image_url: string | null;
    preview_url: string;
    is_officer_signable: boolean;
    officer_function_label: string | null;
    officer_signed: boolean;
    officer_signer_name: string | null;
    officer_signed_at_formatted: string | null;
    review: BaReviewStatus | null;
}

export type BaSignatureStatusMap = Record<string, BaSignatureStatus>;

export interface BaSignatureRequest {
    reffId: string;
    baType: string;
    baLabel?: string;
    customerName?: string;
    previewUrl?: string;
    signerRole?: BaSignerRole;
    onSigned?: (data: BaSignatureStatus | null) => void;
}
