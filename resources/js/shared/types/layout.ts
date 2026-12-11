// Sidebar + header data shared with every Inertia page.
// Built by App\Support\Navigation\SidebarNavigation and
// HandleInertiaRequests::layout(); keep both sides in sync.

export interface NavHeading {
    type: 'heading';
    label: string;
}

export interface NavLink {
    type: 'link';
    label: string;
    /** Font Awesome icon name without the "fa-" prefix. */
    icon: string;
    /** null for menu entries that are not available yet. */
    href: string | null;
    active: boolean;
    /** True when href is an Inertia (Vue) page: visited without a full page load. */
    inertia?: boolean;
    badge?: number | string;
    badgeClass?: string;
    disabled?: boolean;
    /** Red pulsing dot, e.g. Tugas Anda with unsigned documents. */
    dot?: boolean;
    title?: string;
}

export interface NavGroup {
    type: 'group';
    label: string;
    icon: string;
    active: boolean;
    badge?: number;
    badgeClass?: string;
    children: NavLink[];
}

export type NavItem = NavHeading | NavLink | NavGroup;

export interface RecentNotification {
    id: number;
    title: string;
    message: string;
    is_read: boolean;
    created_at_human: string | null;
}

export interface LayoutData {
    navigation: NavItem[];
    footerNavigation: NavLink[];
    unreadNotifications: number;
    recentNotifications: RecentNotification[];
    pendingOfficerTasks: number;
}
