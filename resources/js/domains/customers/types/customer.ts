// Props of the customers pages (CalonPelangganController).

export interface ModuleSummary {
    id: number;
    module_status: string | null;
    tanggal_instalasi?: string | null;
    tanggal_pemasangan?: string | null;
    tanggal_gas_in?: string | null;
}

// A type alias (not an interface) so rows fit DataTable's Record<string, unknown>.
export type CustomerListItem = {
    reff_id_pelanggan: string;
    nama_pelanggan: string;
    jenis_pelanggan: string | null;
    no_telepon: string | null;
    alamat: string | null;
    rt: string | null;
    rw: string | null;
    padukuhan: string | null;
    kelurahan: string | null;
    kecamatan: string | null;
    kota_kabupaten: string | null;
    status: string | null;
    progress_status: string | null;
    latitude: number | string | null;
    longitude: number | string | null;
    keterangan: string | null;
    validation_notes: string | null;
    validated_at: string | null;
    validated_by_name: string | null;
    tanggal_registrasi: string | null;
    created_at: string | null;
    sk_data: ModuleSummary | null;
    sr_data: ModuleSummary | null;
    gas_in_data: ModuleSummary | null;
    /** Has a module approved by Tracer then CGP: selectable in Download Dokumen. */
    downloadable: boolean;
};

export interface CustomerStats {
    total_customers: number;
    pending_validation: number;
    validated_customers: number;
    in_progress_customers: number;
    completed_customers: number;
    cancelled_customers: number;
}

export interface CustomerFilters extends Record<string, string> {
    search: string;
    status: string;
    progress_status: string;
    date_from: string;
    date_to: string;
    sort_by: string;
    sort_direction: string;
    per_page: string;
}

export type DocType = 'gas_in' | 'mgrt' | 'ba_sr' | 'ba_sk' | 'isometrik_sk' | 'isometrik_sr';

/** CustomerDownloadService::photoOptions(): photo slots per module the user may download. */
export interface PhotoDownloadOption {
    module: string;
    label: string;
    slots: { key: string; label: string; isometric: boolean }[];
}

export interface CustomerPermissions {
    docTypes: DocType[];
    /** Bulk / advanced document download (admin, CGP, super admin). */
    download: boolean;
    photoOptions: PhotoDownloadOption[];
    import: boolean;
    export: boolean;
    create: boolean;
    edit: boolean;
    delete: boolean;
    copyWhatsapp: boolean;
}

/** Row of a selected customer kept across pages while picking documents. */
export interface SelectedCustomer {
    reff_id_pelanggan: string;
    nama_pelanggan: string;
}

// ── Detail page (customers/Show) ────────────────────────────────────────────

export type CustomerDetail = Omit<CustomerListItem, 'validated_by_name'> & {
    display_reff_id: string;
    no_ktp: string | null;
    email: string | null;
    provinsi: string | null;
    coordinate_source: string | null;
    progress_percentage: number;
};

export interface ModuleLink {
    id: number;
    status: string;
    /** Photo approvals of the record (documentation photos). */
    photos: number;
    /** Still has photos, BA signatures or an isometric drawing (cancel before deleting). */
    documented: boolean;
}

export type CustomerModules = Record<'sk' | 'sr' | 'gas_in', ModuleLink | null>;

export interface CustomerActivity {
    id: number;
    action: string;
    description: string | null;
    model_type: string;
    time: string | null;
    user: string;
}

export interface CustomerDetailStats {
    photos_total: number;
    photos_approved: number;
    photos_pending: number;
    days_since_registration: number;
}

export interface CustomerDetailPermissions {
    previewBaGasIn: boolean;
    manage: boolean;
    delete: boolean;
    copyWhatsapp: boolean;
    cancelSignature: boolean;
    /** Super admin: delete every documentation photo of SK / SR / Gas In. */
    cancelDocumentation: boolean;
    createSk: boolean;
    createSr: boolean;
    createGasIn: boolean;
}

// ── Create / edit form (customers/Form) ─────────────────────────────────────

export interface CustomerFormFields {
    project_id: string;
    reff_id_pelanggan: string;
    nama_pelanggan: string;
    alamat: string;
    no_telepon: string;
    no_ktp: string;
    email: string;
    provinsi: string;
    kota_kabupaten: string;
    kecamatan: string;
    kelurahan: string;
    padukuhan: string;
    rt: string;
    rw: string;
    jenis_pelanggan: string;
    keterangan: string;
    latitude: string;
    longitude: string;
    coordinate_source: string;
}

export interface CustomerEditData extends CustomerFormFields {
    status: string;
    progress_status: string;
    created_at: string | null;
    updated_at: string | null;
    tanggal_registrasi: string | null;
}

export interface FormProject {
    id: number;
    nama_proyek: string;
    kode_proyek: string;
}

/** Provinsi → Kota → Kecamatan → Kelurahan → Padukuhan[] covered by a project. */
export type RegionTree = Record<string, Record<string, Record<string, Record<string, string[]>>>>;

export interface ProjectRegionHierarchy {
    has_padukuhan_detail: boolean;
    tree: RegionTree;
}

export interface LocationOptionItem {
    id: number;
    parent_id: number | null;
    name: string;
}

export type LocationLevel = 'provinsi' | 'kota_kabupaten' | 'kecamatan' | 'kelurahan';

export type LocationOptions = Record<LocationLevel, LocationOptionItem[]>;
