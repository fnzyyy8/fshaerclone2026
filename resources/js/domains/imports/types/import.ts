// Props and result shapes of the Excel import pages (/imports/*).

export type SummaryColor = 'green' | 'blue' | 'yellow' | 'red';

export interface SummaryItem {
    label: string;
    value: number;
    color: SummaryColor;
}

export interface ImportProject {
    id: number;
    nama_proyek: string;
    kode_proyek: string;
}

/** A refused row of CustomerImportService. */
export interface CustomerImportFailure {
    row: number;
    reff: string | null;
    errors: string[];
}

/** CustomerImportService::import() plus what the controller adds. */
export interface CustomerImportResults {
    mode: 'dry-run' | 'commit';
    project: string;
    file: string;
    total: number;
    created: number;
    updated: number;
    unchanged: number;
    failed: CustomerImportFailure[];
    error?: string;
}
