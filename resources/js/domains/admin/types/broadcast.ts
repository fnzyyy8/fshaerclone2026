// Props of the super admin Broadcasting page (BroadcastController@index).

export type BroadcastRow = {
    id: number;
    title: string | null;
    message: string | null;
    image: string | null;
    is_once: boolean;
    expired: boolean;
    audience_label: string;
    progress: { seen: number; target: number };
    expires_at: string;
    creator: string;
};

export interface BroadcastUserOption {
    id: number;
    name: string;
    username: string;
}

export interface BroadcastPreviewItem {
    title: string | null;
    message: string | null;
    image: string | null;
}
