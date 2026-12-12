// Input module list (SK now; SR / Gas In later): props of modules/RecordIndex.vue,
// sent by Web/SkController with ModuleRecordResource rows.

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
