<script setup lang="ts">
import { mdiPlus } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import ProjectRegionSummary from '@/domains/projects/components/ProjectRegionSummary.vue';
import ProjectRowMenu from '@/domains/projects/components/ProjectRowMenu.vue';
import ProjectSpkSummary from '@/domains/projects/components/ProjectSpkSummary.vue';
import type { ProjectFilters, ProjectListItem } from '@/domains/projects/types/project';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import FilterBar from '@/shared/components/ui/FilterBar.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useListFilters } from '@/shared/composables/useListFilters';
import type { Paginator } from '@/shared/types/pagination';

// /projects — was resources/views/projects/index.blade.php.

const props = defineProps<{ projects: Paginator<ProjectListItem>; filters: ProjectFilters }>();

setLayoutProps({ title: 'Manajemen Proyek' });

const { filters, goToPage } = useListFilters<ProjectFilters>('/projects', { search: '', status: '', per_page: '' }, props.filters);
const { confirm } = useConfirm();

const statusOptions = [
    { value: 'active', label: 'Aktif' },
    { value: 'inactive', label: 'Nonaktif' },
];

// Headers left-aligned like the customers list (Aksi on the right); rows are
// multi-line, so only the cells align to the top.
const columns: DataTableColumn[] = [
    { key: 'proyek', label: 'Proyek', cellClass: 'align-top' },
    { key: 'spk', label: 'SPK & Periode', cellClass: 'align-top' },
    { key: 'wilayah', label: 'Cakupan Wilayah', cellClass: 'align-top' },
    { key: 'data', label: 'Data', cellClass: 'align-top' },
    { key: 'status', label: 'Status', cellClass: 'align-top' },
    { key: 'aksi', label: 'Aksi', class: 'text-right whitespace-nowrap', cellClass: 'align-top' },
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
        <PageHeader title="Manajemen Proyek" subtitle="Kelola daftar proyek, SPK, periode pelaksanaan, dan cakupan wilayah.">
            <template #actions>
                <v-btn color="primary" variant="flat" :prepend-icon="mdiPlus" @click="router.visit('/projects/create')">Tambah Proyek</v-btn>
            </template>
        </PageHeader>

        <FilterBar v-model:search="filters.search" placeholder="Cari nama proyek, kode unik, nomor SPK, atau wilayah...">
            <FilterSelect v-model="filters.status" :options="statusOptions" all-label="Semua Status" aria-label="Status" />
        </FilterBar>

        <DataTable
            :columns="columns"
            :paginator="projects"
            :per-page-options="[5, 15, 25, 50]"
            @per-page="(n) => (filters.per_page = n === 5 ? '' : String(n))"
            row-key="id"
            @page="goToPage"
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
                <ProjectRowMenu :project="row" @delete="destroy(row)" />
            </template>
        </DataTable>
    </div>
</template>
