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
    /** sk / sr / gas_in: the field role that may sign it as officer. */
    module: string | null;
    /** The module's officer, whose profile signature goes on the document. */
    officer_id: number;
    officer_name: string;
    officer_has_signature: boolean;
    /** Why the chosen officer cannot sign this one (set on the page, not by the server). */
    officer_note?: string;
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

/** An officer of the listed documents and their profile signature (data URI, null when none). */
export type OfficerSignature = { id: number; name: string; signature: string | null };

/** An officer a super admin may sign with (BaSignatureService::officerOptions). */
export type OfficerOption = OfficerSignature & { modules: string[]; is_self: boolean };

export interface TaskListResponse {
    success: boolean;
    message?: string;
    pending_count?: number;
    tasks?: OfficerTask[];
}
