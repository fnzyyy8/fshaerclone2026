// Props of the Broadcasting page (BroadcastController@index), for super admins and admins.

export type BroadcastRow = {
    id: number;
    title: string | null;
    message: string | null;
    image: string | null;
    is_once: boolean;
    expired: boolean;
    audience_label: string;
    projects: string[];
    progress: { seen: number; target: number };
    expires_at: string;
    creator: string;
};

export interface BroadcastUserOption {
    id: number;
    name: string;
    username: string;
    project_ids: number[];
}

export interface BroadcastProjectOption {
    id: number;
    name: string;
}

export interface BroadcastPreviewItem {
    title: string | null;
    message: string | null;
    image: string | null;
}
