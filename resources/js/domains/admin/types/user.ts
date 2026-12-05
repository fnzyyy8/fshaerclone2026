// Props and JSON shapes of the User Management page (/admin/users),
// built by AdminController::usersIndex() and the /admin/api/users* endpoints.

export interface UserProject {
    id: number;
    nama_proyek: string;
    kode_proyek: string | null;
}

// A type alias (not an interface) so rows fit DataTable's Record<string, unknown>.
export type ManagedUser = {
    id: number;
    name: string;
    full_name: string;
    username: string;
    email: string;
    is_active: boolean;
    roles: string[];
    projects: UserProject[];
    last_login_human: string;
    created_at_human: string;
};

export interface UserStats {
    total: number;
    active: number;
    inactive: number;
    recent_logins: number;
}

export interface UserFilters extends Record<string, string> {
    search: string;
    role: string;
    is_active: string;
    per_page: string;
}

export interface UserFormData {
    name: string;
    full_name: string;
    username: string;
    email: string;
    password: string;
    password_confirmation: string;
    roles: string[];
    project_ids: number[];
    is_active: boolean;
}

/** One row of user_roles, as GET /admin/api/users/{id}/roles returns it. */
export interface RoleAssignment {
    id: number;
    role: string;
    assigned_at_human?: string;
}
