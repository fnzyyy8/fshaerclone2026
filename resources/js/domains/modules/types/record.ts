// Input modules (SK, SR, Gas In): props of modules/RecordIndex.vue (ModuleRecordResource
// rows) and modules/RecordShow.vue (ModuleDetailService).

import type { BaSignatureStatusMap } from '@/shared/types/ba-signature';

export type PhotoSlotStatus = 'missing' | 'uploaded' | 'corrupted';

export interface PhotoStatus {
    field: string;
    label: string;
    status: PhotoSlotStatus;
}

export interface ModuleRecord {
    id: number;
    reff_id_pelanggan: string;
    customer_name: string | null;
    created_by: string | null;
    /** dd/mm/yyyy, or null when not filled in yet. */
    date: string | null;
    module_status: string;
    rejected_photos_count: number;
    photo_statuses: PhotoStatus[];
    show_url: string;
    /** null when the current user may not edit this record. */
    edit_url: string | null;
    /** null when the current user may not delete records. */
    delete_url: string | null;
}

export interface ModuleInfo {
    key: string;
    title: string;
    subtitle: string;
    date_label: string;
    create_label: string;
    index_url: string;
    create_url: string;
}

export interface ModuleStats {
    total: number;
    draft: number;
    ready: number;
    completed: number;
    rejected: number;
}

export interface ModuleRecordFilters {
    [key: string]: string | null;
    search: string;
    module_status: string;
    tanggal_dari: string | null;
    tanggal_sampai: string | null;
    per_page: string;
}

// ---- Detail page (modules/RecordShow.vue, sent by ModuleDetailService) ----

export interface ModuleRejection {
    by: 'tracer' | 'cgp';
    at: string;
    user: string | null;
    notes: string | null;
}

export interface ModulePhotoSlot {
    field: string;
    label: string;
    required: boolean;
    uploaded_at: string | null;
    url: string | null;
    /** Small copy for the card; the photo itself when it has none. */
    thumb_url: string | null;
    status: string | null;
    rejection: ModuleRejection | null;
}

export interface ModuleTimelineEvent {
    type: 'tracer_approved' | 'cgp_approved' | 'tracer_rejected' | 'cgp_rejected';
    title: string;
    at: string;
    by: string | null;
    notes: string | null;
    /** Photo slot of a rejection. */
    photo: string | null;
}

export interface ModuleCustomer {
    nama_pelanggan: string;
    no_telepon: string | null;
    email: string | null;
    alamat: string | null;
    kelurahan: string | null;
    padukuhan: string | null;
    tanggal_registrasi: string | null;
    status: string | null;
    progress_status: string | null;
    url: string;
}

export type WorkflowActionKey = 'approve_tracer' | 'reject_tracer' | 'approve_cgp' | 'reject_cgp' | 'schedule' | 'complete';

export interface ModuleDocument {
    label: string;
    ba_type: string;
    ba_label: string;
    url: string;
}

export interface ModuleRecordDetail {
    id: number;
    reff_id_pelanggan: string;
    module_status: string;
    status: string;
    info: {
        subtitle: string;
        created_by: string | null;
        created_by_role: string | null;
        date_label: string;
        date: string | null;
        date_ago: string | null;
        created_at: string | null;
        created_ago: string | null;
        extra: { label: string; value: string | number }[];
    };
    progress: {
        tracer_approved_at: string | null;
        cgp_approved_at: string | null;
        tracer_rejected_count: number;
        cgp_rejected_count: number;
    };
    timeline: ModuleTimelineEvent[];
    customer: ModuleCustomer | null;
    /** null for Gas In, which has no materials. */
    materials: { items: { label: string; value: number; unit: string }[]; pipe_total: number | null } | null;
    /** SK only: filled counts of the project's conversion appliances. */
    conversions: { label: string; value: number; unit: string }[];
    photos: ModulePhotoSlot[];
    signature: { title: string; statuses: BaSignatureStatusMap };
    documents: ModuleDocument[];
    workflow: { visible: boolean; actions: { key: WorkflowActionKey; url: string }[] };
    urls: { index: string; edit: string | null };
}
