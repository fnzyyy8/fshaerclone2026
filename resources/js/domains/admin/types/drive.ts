// Stakeholder Google Drive connections (/admin/drive-connections, DriveConnectionController).

export type DriveStatus = 'pending' | 'active' | 'disconnected' | 'error';

export interface DriveConnectionSummary {
    id: number;
    name: string;
    approved_email: string;
    connected_email: string | null;
    webapp_url: string | null;
    folder_url: string | null;
    folder_name: string;
    contents: string[];
    status: DriveStatus;
    projects: { id: number; nama_proyek: string }[];
    connected_at: string | null;
    last_checked_at: string | null;
    last_error: string | null;
}

export interface DriveConnectionDetail extends DriveConnectionSummary {
    token: string;
}

export interface DriveConnectionFormData {
    id: number;
    name: string;
    approved_email: string;
    contents: string[];
    project_ids: number[];
}

export const driveStatusMeta: Record<DriveStatus, { label: string; color: string }> = {
    pending: { label: 'Menunggu tes', color: 'warning' },
    active: { label: 'Terhubung', color: 'success' },
    disconnected: { label: 'Diputus', color: 'grey' },
    error: { label: 'Gagal', color: 'error' },
};

/** Folders the documents go to (DriveConnection::FOLDERS). */
export const driveFolders = ['01. SK/Nama_IdReff', '02. SR/Nama_IdReff', '03. GasIn/Nama_IdReff', '04. Excel Calon Pelanggan'];

export interface DriveUploadRow {
    id: number;
    reff_id_pelanggan: string;
    module: string;
    file_name: string;
    status: 'pending' | 'sent' | 'failed';
    error: string | null;
    attempts: number;
    updated_at: string | null;
}

export interface DriveUploadSummary {
    counts: { sent: number; failed: number };
    recent: DriveUploadRow[];
}

export const driveModuleLabels: Record<string, string> = { sk: 'SK', sr: 'SR', gas_in: 'Gas In', spreadsheet: 'Spreadsheet' };
