<script setup lang="ts">
import { mdiPlus, mdiRefresh } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import { watch } from 'vue';
import ModuleRecordActions from '@/domains/modules/components/ModuleRecordActions.vue';
import ModuleStatCards from '@/domains/modules/components/ModuleStatCards.vue';
import PhotoStatusList from '@/domains/modules/components/PhotoStatusList.vue';
import type { ModuleInfo, ModuleRecord, ModuleRecordFilters, ModuleStats } from '@/domains/modules/types/record';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import FilterBar from '@/shared/components/ui/FilterBar.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { usePageLoading } from '@/shared/composables/usePageLoading';
import { useListFilters } from '@/shared/composables/useListFilters';
import type { Paginator } from '@/shared/types/pagination';

// List page of an input module: /sk now (was resources/views/sk/index.blade.php);
// SR and Gas In can reuse it with their own `module` prop.

const props = defineProps<{
    module: ModuleInfo;
    records: Paginator<ModuleRecord>;
    stats: ModuleStats;
    statuses: { value: string; label: string }[];
    filters: ModuleRecordFilters;
}>();

setLayoutProps({ title: props.module.title });

const { filters, goToPage, reset } = useListFilters<ModuleRecordFilters>(
    props.module.index_url,
    { search: '', module_status: '', tanggal_dari: '', tanggal_sampai: '', per_page: '' },
    props.filters,
);
const { confirm } = useConfirm();
// Menus wait while the list loads or a delete runs (usePageLoading).
const { loading } = usePageLoading();

const columns: DataTableColumn[] = [
    { key: 'reff', label: 'Reff ID', class: 'whitespace-nowrap' },
    { key: 'customer', label: 'Pelanggan' },
    { key: 'date', label: props.module.date_label, class: 'whitespace-nowrap' },
    { key: 'status', label: 'Status' },
    { key: 'photos', label: 'Status Foto', class: 'min-w-60' },
    { key: 'aksi', label: 'Aksi', class: 'text-right whitespace-nowrap' },
];

// The detail, create and edit pages read this key for their "Kembali" button
// (utils/module-form.ts listBackUrl), to return to the same page and filters.
watch(
    () => props.records.current_page,
    (page) => {
        localStorage.setItem(
            `${props.module.key}_pagination_state`,
            JSON.stringify({ page: String(page), search: window.location.search, timestamp: Date.now() }),
        );
    },
    { immediate: true },
);

function reload(): void {
    router.reload({ only: ['records', 'stats'] });
}

async function destroy(record: ModuleRecord): Promise<void> {
    const ok = await confirm({
        title: 'Hapus data?',
        text: `Hapus data ${record.reff_id_pelanggan}${record.customer_name ? ` (${record.customer_name})` : ''}? Semua foto dan file terkait juga akan dihapus.`,
        confirmText: 'Hapus',
        variant: 'danger',
    });
    if (ok && record.delete_url) router.delete(record.delete_url, { preserveScroll: true });
}
</script>

<template>
    <Head :title="module.title" />

    <div class="space-y-6">
        <PageHeader :title="module.title" :subtitle="module.subtitle">
            <template #actions>
                <v-btn variant="tonal" color="neutral" :prepend-icon="mdiRefresh" @click="reload">Refresh</v-btn>
                <v-btn color="primary" variant="flat" :prepend-icon="mdiPlus" :href="module.create_url">{{ module.create_label }}</v-btn>
            </template>
        </PageHeader>

        <ModuleStatCards :stats="stats" />

        <FilterBar v-model:search="filters.search" placeholder="Cari Reff ID, nama pelanggan, atau status..." @reset="reset">
            <FilterSelect v-model="filters.module_status" :options="statuses" all-label="Semua Status" aria-label="Status" />
            <DatePickerField v-model="filters.tanggal_dari" :label="`${module.date_label} dari`" clearable :max="filters.tanggal_sampai || undefined" />
            <DatePickerField v-model="filters.tanggal_sampai" :label="`${module.date_label} sampai`" clearable :min="filters.tanggal_dari || undefined" />
        </FilterBar>

        <DataTable
            :columns="columns"
            :paginator="records"
            :per-page-options="[15, 25, 50, 100]"
            row-key="id"
            :loading="loading"
            :empty-title="`Belum ada ${module.title}`"
            empty-description="Ubah filter atau buat data baru."
            @page="goToPage"
            @per-page="(n) => (filters.per_page = n === 15 ? '' : String(n))"
        >
            <template #cell-reff="{ row }">
                <a :href="row.show_url" class="font-mono font-semibold text-aergas-navy hover:underline">{{ row.reff_id_pelanggan }}</a>
            </template>
            <template #cell-customer="{ row }">
                <div class="font-medium text-gray-900">{{ row.customer_name ?? '-' }}</div>
                <div v-if="row.created_by" class="mt-0.5 text-xs text-gray-500">Dibuat oleh {{ row.created_by }}</div>
            </template>
            <template #cell-date="{ row }">{{ row.date ?? '-' }}</template>
            <template #cell-status="{ row }">
                <StatusBadge :status="row.module_status" />
                <div v-if="row.rejected_photos_count" class="mt-1 text-xs text-red-600">{{ row.rejected_photos_count }} foto ditolak</div>
            </template>
            <template #cell-photos="{ row }"><PhotoStatusList :photos="row.photo_statuses" /></template>
            <template #cell-aksi="{ row }"><ModuleRecordActions :record="row" :disabled="loading" @delete="destroy(row)" /></template>
        </DataTable>
    </div>
</template>
