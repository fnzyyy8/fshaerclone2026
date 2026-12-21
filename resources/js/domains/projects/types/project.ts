// Shapes sent by App\Http\Controllers\Web\ProjectController.

export type RegionLevel = 'provinsi' | 'kota_kabupaten' | 'kecamatan' | 'kelurahan' | 'padukuhan';

export interface ProjectListSpk {
    id: number;
    judul_spk: string;
    nomor_spk: string | null;
    keterangan: string | null;
    file_url: string | null;
}

export type ProjectListItem = {
    id: number;
    nama_proyek: string;
    kode_proyek: string;
    area: string | null;
    nomor_spk: string | null;
    spk_url: string | null;
    tanggal_mulai: string | null;
    tanggal_selesai: string | null;
    has_padukuhan_detail: boolean;
    is_active: boolean;
    users_count: number;
    customers_count: number;
    jalur_clusters_count: number;
    /** First SPK document with a file (the icon under the SPK number). */
    first_spk_url: string | null;
    /** Measured nightly by projects:measure-storage; null before the first run. */
    storage: ProjectStorage | null;
    spks: ProjectListSpk[];
};

export interface ProjectStorage {
    total_bytes: number;
    /** e.g. { "Foto SK": 1234, "Database": 567 } */
    breakdown: Record<string, number>;
}

export interface ProjectFilters extends Record<string, string> {
    search: string;
    status: string;
    /** '' = the default 5 rows */
    per_page: string;
    /** nama_proyek | customers_count | storage; '' = newest first */
    sort_by: string;
    sort_direction: string;
}

export interface ProjectFormData {
    id: number | null;
    nama_proyek: string;
    kode_proyek: string;
    /** Area printed on the BA PDFs. */
    area: string;
    nomor_spk: string;
    tanggal_mulai: string;
    tanggal_selesai: string;
    is_active: boolean;
    has_padukuhan_detail: boolean;
}

export interface ProjectRegion {
    provinsi: string;
    kota_kabupaten: string;
    kecamatan: string;
    kelurahan: string;
    padukuhan: string;
}

/** An SPK row of the form. `file` is a new upload; preview_url is the stored one. */
export interface ProjectSpkRow {
    id: number | null;
    judul_spk: string;
    nomor_spk: string;
    keterangan: string;
    has_file: boolean;
    original_name: string;
    preview_url: string | null;
    remove_file: boolean;
    file: File | null;
}

/** A conversion appliance of the project (kompor, water heater, ...); kode = BA placeholder {{konversi.kode}}. */
export interface ProjectConversionItemRow {
    id: number | null;
    kode: string;
    nama: string;
    satuan: string;
    is_active: boolean;
    /** Already counted in an SK: kode is fixed and the row can only be deactivated. */
    used: boolean;
}

export interface ProjectDetailConversionItem {
    kode: string;
    nama: string;
    satuan: string;
    is_active: boolean;
}

export interface LocationOption {
    id: number;
    parent_id: number | null;
    name: string;
}

export type LocationHierarchy = Record<Exclude<RegionLevel, 'padukuhan'>, LocationOption[]>;

// Detail page (ProjectController::show).

export interface ProjectDetail {
    id: number;
    nama_proyek: string;
    kode_proyek: string;
    area: string | null;
    nomor_spk: string | null;
    tanggal_mulai: string | null;
    tanggal_selesai: string | null;
    is_active: boolean;
    customers_count: number;
    users_count: number;
}

export interface ProjectDetailRegion {
    provinsi: string | null;
    kota_kabupaten: string | null;
    kecamatan: string | null;
    kelurahan: string | null;
    padukuhan: string | null;
}

/** A BA type from BaSignature::registry(), e.g. ba_sk "BA SK". */
export interface BaTypeOption {
    key: string;
    label: string;
    short_label: string;
    module: string;
}

/** The active BA template (Word) of one SPK and BA type. */
export interface BaTemplateInfo {
    id: number;
    original_name: string;
    size: number;
    /** e.g. "calon_pelanggan.nama_pelanggan", "sk_data.tanggal_instalasi|hari" */
    placeholders: string[];
    uploaded_at: string | null;
    uploaded_by: string | null;
    preview_url: string;
    download_url: string;
}

export interface ProjectDetailSpk extends ProjectListSpk {
    /** Keyed by BA type, e.g. ba_sk. */
    ba_templates: Record<string, BaTemplateInfo>;
}
