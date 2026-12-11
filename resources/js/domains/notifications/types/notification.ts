// Data of the notifications domain, as NotificationController::index() sends it.

export type NotificationPriority = 'low' | 'medium' | 'high' | 'urgent';

export interface Notification {
    id: number;
    type: string;
    title: string;
    message: string;
    priority: NotificationPriority | null;
    is_read: boolean;
    created_at_human: string | null;
    read_at_human: string | null;
}

/** NotificationService::getUserNotificationStats() */
export interface NotificationStats {
    total: number;
    unread: number;
    read: number;
    last_7_days: number;
}

/** Query string filters of /notifications. */
export interface NotificationFilters extends Record<string, string> {
    q: string;
    /** '' = all, '0' = unread, '1' = read */
    is_read: string;
    type: string;
    priority: string;
    /** '' = the default 5 rows */
    per_page: string;
}

export interface NotificationTypeOption {
    value: string;
    label: string;
}
