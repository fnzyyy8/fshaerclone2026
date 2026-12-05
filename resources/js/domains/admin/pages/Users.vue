<script setup lang="ts">
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import UserFormModal from '@/domains/admin/components/UserFormModal.vue';
import UserRolesModal from '@/domains/admin/components/UserRolesModal.vue';
import { useUserForm } from '@/domains/admin/composables/useUserForm';
import { useUserRoles } from '@/domains/admin/composables/useUserRoles';
import { deleteUser, toggleUser } from '@/domains/admin/services/userApi';
import type { ManagedUser, UserFilters, UserProject, UserStats } from '@/domains/admin/types/user';
import { roleBadgeClass, roleLabel } from '@/domains/admin/utils/user-roles';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import Pagination from '@/shared/components/ui/Pagination.vue';
import SearchInput from '@/shared/components/ui/SearchInput.vue';
import StatCard from '@/shared/components/ui/StatCard.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useListFilters } from '@/shared/composables/useListFilters';
import { useToast } from '@/shared/composables/useToast';
import type { Paginator } from '@/shared/types/pagination';

// /admin/users — was resources/views/admin/users.blade.php.

const props = defineProps<{
    users: Paginator<ManagedUser>;
    stats: UserStats;
    roles: string[];
    projects: UserProject[];
    filters: Partial<UserFilters>;
}>();

setLayoutProps({ title: 'User Management' });

const { filters, goToPage } = useListFilters<UserFilters>('/admin/users', { search: '', role: '', is_active: '', per_page: '' }, props.filters, 500);
const { confirm } = useConfirm();
const toast = useToast();
const authId = usePage().props.auth.user?.id;

function reload(): void {
    router.reload({ only: ['users', 'stats'] });
}

const userForm = useUserForm(reload);
const userRoles = useUserRoles(() => props.roles, reload);

const roleOptions = () => props.roles.map((role) => ({ value: role, label: roleLabel(role) }));
const statusOptions = [
    { value: '1', label: 'Active' },
    { value: '0', label: 'Inactive' },
];
const perPageOptions = [25, 50, 100].map((n) => ({ value: String(n), label: `${n} / halaman` }));

const columns: DataTableColumn[] = [
    { key: 'user', label: 'User' },
    { key: 'roles', label: 'Role' },
    { key: 'projects', label: 'Proyek' },
    { key: 'status', label: 'Status' },
    { key: 'last_login_human', label: 'Last Login', class: 'whitespace-nowrap text-sm text-gray-500' },
    { key: 'created_at_human', label: 'Created', class: 'whitespace-nowrap text-sm text-gray-500' },
    { key: 'actions', label: 'Actions', class: 'text-right whitespace-nowrap' },
];

const isSuperAdmin = (user: ManagedUser) => user.roles.includes('super_admin');

async function toggle(user: ManagedUser): Promise<void> {
    const ok = await confirm({ text: `${user.is_active ? 'Nonaktifkan' : 'Aktifkan'} user "${user.username}"?`, variant: user.is_active ? 'danger' : 'primary' });
    if (!ok) return;
    const result = await toggleUser(user.id);
    if (result.success) {
        toast.success(result.message ?? 'User status updated');
        reload();
    } else {
        toast.error(result.message ?? 'Failed to update user status');
    }
}

async function destroy(user: ManagedUser): Promise<void> {
    const ok = await confirm({
        title: 'Hapus user?',
        text: `Hapus user "${user.username}"? Tindakan ini tidak dapat dibatalkan.`,
        confirmText: 'Hapus',
        variant: 'danger',
    });
    if (!ok) return;
    const result = await deleteUser(user.id);
    if (result.success) {
        toast.success(result.message ?? 'User deleted');
        reload();
    } else {
        toast.error(result.message ?? 'Failed to delete user');
    }
}
</script>

<template>
    <Head title="User Management" />

    <div class="space-y-6">
        <PageHeader title="User Management" subtitle="Manage system users and their permissions">
            <template #actions>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg bg-gray-100 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-200"
                    @click="reload"
                >
                    <i class="fas fa-sync-alt"></i><span>Refresh</span>
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-2 text-sm font-medium text-white hover:shadow-lg"
                    @click="userForm.start(null)"
                >
                    <i class="fas fa-plus"></i><span>Add User</span>
                </button>
            </template>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <StatCard label="Total Users" :value="stats.total" icon="users" color="blue" />
            <StatCard label="Active Users" :value="stats.active" icon="check-circle" color="green" />
            <StatCard label="Inactive Users" :value="stats.inactive" icon="times-circle" color="red" />
            <StatCard label="Login 7 Hari" :value="stats.recent_logins" icon="clock" color="purple" />
        </div>

        <div class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs md:grid-cols-4">
            <SearchInput v-model="filters.search" placeholder="Search by name, username, email..." />
            <FilterSelect v-model="filters.role" :options="roleOptions()" all-label="All Roles" aria-label="Role" />
            <FilterSelect v-model="filters.is_active" :options="statusOptions" all-label="All Status" aria-label="Status" />
            <FilterSelect v-model="filters.per_page" :options="perPageOptions" all-label="15 / halaman" aria-label="Per halaman" />
        </div>

        <DataTable :columns="columns" :rows="users.data" row-key="id" empty-title="Tidak ada user" empty-description="Tidak ada user yang cocok dengan filter.">
            <template #cell-user="{ row }">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-linear-to-br from-aergas-navy to-aergas-orange text-sm font-medium text-white">
                        {{ (row.name || 'U').charAt(0).toUpperCase() }}
                    </div>
                    <div class="text-sm">
                        <div class="font-medium text-gray-900">{{ row.full_name || row.name }}</div>
                        <div class="text-gray-500">{{ row.username }}</div>
                        <div class="text-gray-500">{{ row.email }}</div>
                    </div>
                </div>
            </template>
            <template #cell-roles="{ row }">
                <div class="flex flex-wrap gap-1">
                    <span v-for="role in row.roles" :key="role" class="rounded-full px-2.5 py-0.5 text-xs font-medium" :class="roleBadgeClass(role)">
                        {{ roleLabel(role) }}
                    </span>
                    <span v-if="row.roles.length === 0" class="text-xs text-gray-500 italic">No Role</span>
                </div>
            </template>
            <template #cell-projects="{ row }">
                <div class="flex flex-wrap gap-1">
                    <span v-if="isSuperAdmin(row)" class="rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-medium text-indigo-800">Semua Proyek</span>
                    <template v-else>
                        <span
                            v-for="project in row.projects"
                            :key="project.id"
                            :title="project.nama_proyek"
                            class="rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-800"
                        >
                            {{ project.kode_proyek || project.nama_proyek }}
                        </span>
                        <span v-if="row.projects.length === 0" class="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700">
                            Belum Ada Proyek
                        </span>
                    </template>
                </div>
            </template>
            <template #cell-status="{ row }">
                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium" :class="row.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'">
                    {{ row.is_active ? 'Active' : 'Inactive' }}
                </span>
            </template>
            <template #cell-actions="{ row }">
                <div class="inline-flex items-center gap-1">
                    <button type="button" class="rounded-sm p-1.5 text-purple-600 hover:text-purple-900" title="Manage Roles" @click="userRoles.start(row)">
                        <i class="fas fa-users-cog"></i>
                    </button>
                    <button type="button" class="rounded-sm p-1.5 text-blue-600 hover:text-blue-900" title="Edit User" @click="userForm.start(row)">
                        <i class="fas fa-edit"></i>
                    </button>
                    <button
                        type="button"
                        class="rounded-sm p-1.5"
                        :class="row.is_active ? 'text-red-600 hover:text-red-900' : 'text-green-600 hover:text-green-900'"
                        :title="row.is_active ? 'Deactivate User' : 'Activate User'"
                        @click="toggle(row)"
                    >
                        <i class="fas" :class="row.is_active ? 'fa-ban' : 'fa-check'"></i>
                    </button>
                    <button
                        v-if="!isSuperAdmin(row) && row.id !== authId"
                        type="button"
                        class="rounded-sm p-1.5 text-red-600 hover:text-red-900"
                        title="Delete User"
                        @click="destroy(row)"
                    >
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </template>
            <template #footer><Pagination :paginator="users" @change="goToPage" /></template>
        </DataTable>
    </div>

    <UserFormModal :state="userForm" :roles="roles" :projects="projects" />
    <UserRolesModal :state="userRoles" />
</template>
