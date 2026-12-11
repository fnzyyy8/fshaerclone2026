<script setup lang="ts">
import { mdiAccountCog, mdiAccountGroup, mdiCancel, mdiCheck, mdiCheckCircle, mdiClockOutline, mdiCloseCircle, mdiDelete, mdiPencil, mdiPlus, mdiRefresh } from '@mdi/js';
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import UserFormModal from '@/domains/admin/components/UserFormModal.vue';
import UserRolesModal from '@/domains/admin/components/UserRolesModal.vue';
import { useUserForm } from '@/domains/admin/composables/useUserForm';
import { useUserRoles } from '@/domains/admin/composables/useUserRoles';
import { deleteUser, toggleUser } from '@/domains/admin/services/userApi';
import type { ManagedUser, UserFilters, UserProject, UserStats } from '@/domains/admin/types/user';
import { roleBadgeClass, roleLabel } from '@/domains/admin/utils/user-roles';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import FilterBar from '@/shared/components/ui/FilterBar.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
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
                <v-btn variant="tonal" color="neutral" :prepend-icon="mdiRefresh" @click="reload">Refresh</v-btn>
                <v-btn color="primary" variant="flat" :prepend-icon="mdiPlus" @click="userForm.start(null)">Add User</v-btn>
            </template>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <StatCard label="Total Users" :value="stats.total" :icon="mdiAccountGroup" color="blue" />
            <StatCard label="Active Users" :value="stats.active" :icon="mdiCheckCircle" color="green" />
            <StatCard label="Inactive Users" :value="stats.inactive" :icon="mdiCloseCircle" color="red" />
            <StatCard label="Login 7 Hari" :value="stats.recent_logins" :icon="mdiClockOutline" color="purple" />
        </div>

        <FilterBar v-model:search="filters.search" placeholder="Search by name, username, email...">
            <FilterSelect v-model="filters.role" :options="roleOptions()" all-label="All Roles" aria-label="Role" />
            <FilterSelect v-model="filters.is_active" :options="statusOptions" all-label="All Status" aria-label="Status" />
        </FilterBar>

        <DataTable
            :columns="columns"
            :paginator="users"
            row-key="id"
            :per-page-options="[5, 15, 25, 50, 100]"
            @page="goToPage"
            @per-page="(n) => (filters.per_page = n === 5 ? '' : String(n))"
            empty-title="Tidak ada user" empty-description="Tidak ada user yang cocok dengan filter.">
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
                    <v-btn :icon="mdiAccountCog" variant="text" size="small" color="#9333ea" title="Manage Roles" @click="userRoles.start(row)" />
                    <v-btn :icon="mdiPencil" variant="text" size="small" color="warning" title="Edit User" @click="userForm.start(row)" />
                    <v-btn
                        :icon="row.is_active ? mdiCancel : mdiCheck"
                        variant="text"
                        size="small"
                        :color="row.is_active ? 'error' : 'success'"
                        :title="row.is_active ? 'Deactivate User' : 'Activate User'"
                        @click="toggle(row)"
                    />
                    <v-btn v-if="!isSuperAdmin(row) && row.id !== authId" :icon="mdiDelete" variant="text" size="small" color="error" title="Delete User" @click="destroy(row)" />
                </div>
            </template>
        </DataTable>
    </div>

    <UserFormModal :state="userForm" :roles="roles" :projects="projects" />
    <UserRolesModal :state="userRoles" />
</template>
