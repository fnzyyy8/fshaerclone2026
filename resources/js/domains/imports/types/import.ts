// Props and result shapes of the Excel import pages (/imports/*, /customers/import-bulk-data).

export type SummaryColor = 'green' | 'blue' | 'yellow' | 'red';

export interface SummaryItem {
    label: string;
    value: number;
    color: SummaryColor;
}

/** CalonPelangganBulkImport::getSummary(). */
export interface BulkUpdatedDetail {
    row: number;
    reff_id: string;
    nama_pelanggan: string;
    field_count: number;
    updated_fields?: string;
    changes?: Record<string, { old: string | null; new: string }>;
    skipped_count?: number;
    all_skipped?: boolean;
    skipped_fields?: { field: string; existing_value: string; excel_value: string }[];
}

export interface BulkSummary {
    total_rows: number;
    updated: number;
    skipped: number;
    not_found_count: number;
    missing_reff_count: number;
    not_found_reff_ids: { row: number; reff_id: string; reason: string }[];
    missing_reff_ids: { row: number; reason: string }[];
    updated_details: BulkUpdatedDetail[];
    errors: string[];
    force_update: boolean;
}

export interface BulkPreview {
    message: string;
    summary?: BulkSummary;
    temp_file?: string;
    force_update: boolean;
}

export interface BulkResults {
    success: boolean;
    message: string;
    summary?: BulkSummary;
    errors?: string[];
}
