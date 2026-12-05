// One BA document waiting for (or signed with) the officer's signature,
// from BaSignatureService::getOfficerTasksForUser().

export type OfficerTask = {
    id: number;
    key: string;
    reff_id_pelanggan: string;
    nama_pelanggan: string;
    alamat: string;
    kelurahan: string;
    ba_type: string;
    ba_label: string;
    ba_short_label: string;
    function_label: string;
    customer_signer_name: string | null;
    customer_signed_at: string | null;
    customer_signed_at_formatted: string | null;
    officer_signed: boolean;
    officer_signer_name: string | null;
    officer_signed_at: string | null;
    officer_signed_at_formatted: string | null;
    preview_url: string;
};

export type TaskTab = 'pending' | 'signed';

export interface TaskListResponse {
    success: boolean;
    message?: string;
    pending_count?: number;
    tasks?: OfficerTask[];
}
