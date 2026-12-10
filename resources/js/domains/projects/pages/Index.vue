<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import ProjectRegionSummary from '@/domains/projects/components/ProjectRegionSummary.vue';
import ProjectSpkSummary from '@/domains/projects/components/ProjectSpkSummary.vue';
import type { ProjectFilters, ProjectListItem } from '@/domains/projects/types/project';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import Pagination from '@/shared/components/ui/Pagination.vue';
import SearchInput from '@/shared/components/ui/SearchInput.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useListFilters } from '@/shared/composables/useListFilters';
import type { Paginator } from '@/shared/types/pagination';

// /projects — was resources/views/projects/index.blade.php.

const props = defineProps<{ projects: Paginator<ProjectListItem>; filters: ProjectFilters }>();

setLayoutProps({ title: 'Manajemen Proyek' });

const { filters, goToPage } = useListFilters<ProjectFilters>('/projects', { search: '', status: '' }, props.filters);
const { confirm } = useConfirm();

const statusOptions = [
    { value: 'active', label: 'Aktif' },
    { value: 'inactive', label: 'Nonaktif' },
];

const columns: DataTableColumn[] = [
    { key: 'proyek', label: 'Proyek', class: 'align-top' },
    { key: 'spk', label: 'SPK & Periode', class: 'align-top' },
    { key: 'wilayah', label: 'Cakupan Wilayah', class: 'align-top' },
    { key: 'data', label: 'Data', class: 'align-top text-center' },
    { key: 'status', label: 'Status', class: 'align-top text-center' },
    { key: 'aksi', label: 'Aksi', class: 'align-top text-right whitespace-nowrap' },
];

async function destroy(project: ProjectListItem): Promise<void> {
    const ok = await confirm({
        title: 'Hapus proyek?',
        text: `Hapus proyek ${project.nama_proyek}? Data pelanggan tidak akan terhapus namun tidak terikat ke proyek ini lagi.`,
        confirmText: 'Hapus',
        variant: 'danger',
    });
    if (ok) router.delete(`/projects/${project.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Manajemen Proyek" />

    <div class="space-y-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Manajemen Proyek</h1>
                <p class="mt-1 text-sm text-gray-600">Kelola daftar proyek, SPK, periode pelaksanaan, dan cakupan wilayah.</p>
            </div>
            <Link
                href="/projects/create"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-2.5 text-sm font-semibold text-white transition-all hover:shadow-md"
            >
                <i class="fas fa-plus"></i><span>Tambah Proyek</span>
            </Link>
        </div>

        <div class="grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs md:grid-cols-3">
            <div class="md:col-span-2">
                <SearchInput v-model="filters.search" placeholder="Cari nama proyek, kode unik, nomor SPK, atau wilayah..." />
            </div>
            <FilterSelect v-model="filters.status" :options="statusOptions" all-label="Semua Status" aria-label="Status" />
        </div>

        <DataTable
            :columns="columns"
            :rows="projects.data"
            row-key="id"
            empty-title="Belum ada data proyek"
            empty-description='Klik "Tambah Proyek" untuk membuat proyek baru.'
        >
            <template #cell-proyek="{ row }">
                <div class="font-semibold text-gray-900">{{ row.nama_proyek }}</div>
                <div class="mt-0.5 inline-flex items-center rounded-sm bg-aergas-light-blue px-2 py-0.5 font-mono text-xs font-medium text-aergas-navy">
                    {{ row.kode_proyek }}
                </div>
                <div class="mt-1 text-xs text-gray-500">Area: {{ row.area || '-' }}</div>
            </template>
            <template #cell-spk="{ row }"><ProjectSpkSummary :project="row" /></template>
            <template #cell-wilayah="{ row }"><ProjectRegionSummary :project="row" /></template>
            <template #cell-data="{ row }">
                <div class="space-y-0.5 text-xs text-gray-600">
                    <div><span class="font-semibold text-gray-900">{{ row.users_count }}</span> Akun</div>
                    <div><span class="font-semibold text-gray-900">{{ row.customers_count }}</span> Pelanggan</div>
                    <div><span class="font-semibold text-gray-900">{{ row.jalur_clusters_count }}</span> Cluster</div>
                </div>
            </template>
            <template #cell-status="{ row }">
                <span
                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                    :class="row.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600'"
                >
                    {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
            </template>
            <template #cell-aksi="{ row }">
                <div class="inline-flex items-center gap-2">
                    <Link :href="`/projects/${row.id}/edit`" class="inline-flex items-center gap-1 rounded-lg bg-blue-50 px-3 py-1.5 text-xs font-medium text-blue-700 hover:bg-blue-100">
                        <i class="fas fa-edit"></i> Edit
                    </Link>
                    <button type="button" class="inline-flex items-center gap-1 rounded-lg bg-red-50 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-100" @click="destroy(row)">
                        <i class="fas fa-trash"></i> Hapus
                    </button>
                </div>
            </template>
            <template #footer><Pagination :paginator="projects" @change="goToPage" /></template>
        </DataTable>
    </div>
</template>
