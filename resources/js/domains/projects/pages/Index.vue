<script setup lang="ts">
import {mdiFileDocumentOutline, mdiPlus, mdiRefresh} from '@mdi/js';
import {Head, Link, router, setLayoutProps, usePage} from '@inertiajs/vue3';
import ProjectRowMenu from '@/domains/projects/components/ProjectRowMenu.vue';
import ProjectStorageCell from '@/domains/projects/components/ProjectStorageCell.vue';
import type {ProjectFilters, ProjectListItem} from '@/domains/projects/types/project';
import DataTable, {type DataTableColumn, type DataTableSort} from '@/shared/components/ui/DataTable.vue';
import FilterBar from '@/shared/components/ui/FilterBar.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import {useConfirm} from '@/shared/composables/useConfirm';
import {useListFilters} from '@/shared/composables/useListFilters';
import type {Paginator} from '@/shared/types/pagination';
import {pdfTabUrl} from '@/shared/utils/pdf-tab';
import {computed} from "vue";

// /projects — was resources/views/projects/index.blade.php.

const props = defineProps<{ projects: Paginator<ProjectListItem>; filters: ProjectFilters }>();

setLayoutProps({title: 'Manajemen Proyek'});

const {filters, goToPage} = useListFilters<ProjectFilters>(
    '/projects',
    {search: '', status: '', per_page: '', sort_by: '', sort_direction: ''},
    props.filters,
);
const {confirm} = useConfirm();

const statusOptions = [
    {value: 'active', label: 'Aktif'},
    {value: 'inactive', label: 'Nonaktif'},
];

const columns: DataTableColumn[] = [
    {key: 'proyek', label: 'Proyek', sortKey: 'nama_proyek'},
    {key: 'spk', label: 'SPK'},
    {key: 'pelanggan', label: 'Pelanggan', class: 'whitespace-nowrap', sortKey: 'customers_count'},
    {key: 'status', label: 'Status'},
    {key: 'memori', label: 'Memori', class: 'whitespace-nowrap', sortKey: 'storage'},
    {key: 'aksi', label: 'Aksi', class: 'text-right whitespace-nowrap'},
];

function applySort(sort: DataTableSort): void {
    filters.sort_by = sort.by;
    filters.sort_direction = sort.direction;
}

/** Latest SPK number (used on the BA documents); the old single field before SPK rows existed. */
function spkNumber(project: ProjectListItem): string {
    return [...project.spks].reverse().find((spk) => spk.nomor_spk)?.nomor_spk ?? project.nomor_spk ?? '-';
}

function refreshStorage(): void {
    router.post('/projects/storage/refresh', {}, {preserveScroll: true});
}

async function destroy(project: ProjectListItem): Promise<void> {
    const ok = await confirm({
        title: 'Hapus proyek?',
        text: `Hapus proyek ${project.nama_proyek}? Data pelanggan tidak akan terhapus namun tidak terikat ke proyek ini lagi.`,
        confirmText: 'Hapus',
        variant: 'danger',
    });
    if (ok) router.delete(`/projects/${project.id}`, {preserveScroll: true});
}

const isSuperAdmin = computed(() => usePage().props.auth.user?.roles.includes('super_admin') ?? false)
</script>

<template>
    <Head title="Manajemen Proyek"/>

    <div class="space-y-6">
        <PageHeader title="Manajemen Proyek"
                    subtitle="Kelola daftar proyek, SPK, periode pelaksanaan, cakupan wilayah, dan pemakaian memori.">
            <template v-if="isSuperAdmin" #actions>
                <v-btn
                    variant="tonal"
                    color="neutral"
                    :prepend-icon="mdiRefresh"
                    title="Hitung ulang memori semua proyek (otomatis setiap malam pukul 01:30)"
                    @click="refreshStorage"
                >
                    Hitung Ulang Memori
                </v-btn>
                <v-btn color="primary" variant="flat" :prepend-icon="mdiPlus" @click="router.visit('/projects/create')">
                    Tambah Proyek
                </v-btn>
            </template>
        </PageHeader>

        <FilterBar v-model:search="filters.search"
                   placeholder="Cari nama proyek, kode unik, nomor SPK, atau wilayah...">
            <FilterSelect v-model="filters.status" :options="statusOptions" all-label="Semua Status"
                          aria-label="Status"/>
        </FilterBar>

        <DataTable
            :columns="columns"
            :paginator="projects"
            :sort="{ by: filters.sort_by, direction: filters.sort_direction }"
            :per-page-options="[5, 15, 25, 50]"
            row-key="id"
            empty-title="Belum ada data proyek"
            empty-description='Klik "Tambah Proyek" untuk membuat proyek baru.'
            @page="goToPage"
            @sort="applySort"
            @per-page="(n) => (filters.per_page = n === 5 ? '' : String(n))"
        >
            <template #cell-proyek="{ row }">
                <Link :href="`/projects/${row.id}`"
                      class="font-semibold text-gray-900 hover:text-aergas-navy hover:underline">{{ row.nama_proyek }}
                </Link>
                <div class="mt-0.5 text-xs text-gray-500">
                    <span class="font-mono font-medium text-aergas-navy">{{ row.kode_proyek }}</span>
                    <span v-if="row.area"> - {{ row.area }}</span>
                </div>
            </template>
            <template #cell-spk="{ row }">
                <div class="text-sm text-gray-800">{{ spkNumber(row) }}</div>
                <v-btn
                    v-if="row.first_spk_url"
                    :href="pdfTabUrl(row.first_spk_url)"
                    target="_blank"
                    rel="noopener"
                    :icon="mdiFileDocumentOutline"
                    variant="text"
                    size="x-small"
                    color="primary"
                    class="-ml-1.5"
                    title="Buka SPK pertama"
                    aria-label="Buka SPK pertama"
                />
            </template>
            <template #cell-pelanggan="{ row }">
                <span class="font-semibold text-gray-900">{{ row.customers_count.toLocaleString('id-ID') }}</span>
            </template>
            <template #cell-status="{ row }">
                <span
                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                    :class="row.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600'"
                >
                    {{ row.is_active ? 'Aktif' : 'Tidak Aktif' }}
                </span>
            </template>
            <template #cell-memori="{ row }">
                <ProjectStorageCell :storage="row.storage"/>
            </template>
            <template #cell-aksi="{ row }">
                <ProjectRowMenu :project="row" @delete="destroy(row)"/>
            </template>
        </DataTable>
    </div>
</template>
