import type { RoleAssignment, UserFormData } from '@/domains/admin/types/user';
import { api } from '@/shared/utils/api';

// JSON endpoints behind the User Management page.

type SaveResult = { errors?: Record<string, string[]> };

export function saveUser(id: number | null, data: Partial<UserFormData>) {
    return api<SaveResult>(
        id ? { method: 'put', url: `/admin/api/users/${id}`, data } : { method: 'post', url: '/admin/api/users', data },
        'Network error. Please check your connection and try again.',
    );
}

export function toggleUser(id: number) {
    return api({ method: 'patch', url: `/admin/api/users/${id}/toggle` }, 'Failed to update user status');
}

export function deleteUser(id: number) {
    return api({ method: 'delete', url: `/admin/api/users/${id}` }, 'Failed to delete user');
}

export function fetchUserRoles(id: number) {
    return api<{ data?: { active_roles: string[]; all_roles: RoleAssignment[] } }>({ url: `/admin/api/users/${id}/roles` }, 'Failed to load user roles');
}

export function assignRole(id: number, role: string) {
    return api({ method: 'post', url: `/admin/api/users/${id}/roles/assign`, data: { role } }, 'Failed to assign role');
}

export function removeRole(id: number, role: string) {
    return api({ method: 'delete', url: `/admin/api/users/${id}/roles/remove`, data: { role } }, 'Failed to remove role');
}

export function syncRoles(id: number, roles: string[]) {
    return api({ method: 'put', url: `/admin/api/users/${id}/roles/sync`, data: { roles } }, 'Failed to assign roles');
}
