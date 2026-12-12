<script setup lang="ts">
import { mdiArrowLeft, mdiClipboardCheckOutline, mdiRefresh } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import ReviewModuleStatus from '@/domains/approvals/components/ReviewModuleStatus.vue';
import ReviewStatCards from '@/domains/approvals/components/ReviewStatCards.vue';
import type { ReviewCustomer, ReviewFilters, ReviewInfo, ReviewStats } from '@/domains/approvals/types/review';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import FilterBar from '@/shared/components/ui/FilterBar.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import { useListFilters } from '@/shared/composables/useListFilters';
import type { Paginator } from '@/shared/types/pagination';

// Customer list of the tracer review (/approvals/tracer/customers, was
// approvals/tracer/customers.blade.php) and of the CGP review (/approvals/cgp/customers).
// The photo review page of a customer is still Blade, so "Review" is a plain link.

const props = defineProps<{
    review: ReviewInfo;
    customers: Paginator<ReviewCustomer>;
    stats: ReviewStats;
    statuses: { value: string; label: string }[];
    filters: ReviewFilters;
}>();

setLayoutProps({ title: props.review.title });

const { filters, goToPage, reset } = useListFilters<ReviewFilters>(
    props.review.index_url,
    { search: '', status: '', date_from: '', date_to: '', date_module: '' },
    props.filters,
);

const moduleOptions = [
    { value: 'sk', label: 'Tanggal SK' },
    { value: 'sr', label: 'Tanggal SR' },
    { value: 'gas_in', label: 'Tanggal Gas In' },
];

const columns: DataTableColumn[] = [
    { key: 'customer', label: 'Pelanggan' },
    { key: 'modules', label: 'Status Review', class: 'min-w-72' },
    { key: 'aksi', label: 'Aksi', class: 'text-right whitespace-nowrap' },
];

function reload(): void {
    router.reload({ only: ['customers', 'stats'] });
}
</script>

<template>
    <Head :title="review.title" />

    <div class="space-y-6">
        <PageHeader :title="review.title" :subtitle="review.subtitle">
            <template #actions>
                <v-btn variant="text" color="neutral" :prepend-icon="mdiArrowLeft" :href="review.dashboard_url">Dashboard</v-btn>
                <v-btn variant="tonal" color="neutral" :prepend-icon="mdiRefresh" @click="reload">Refresh</v-btn>
            </template>
        </PageHeader>

        <ReviewStatCards :stats="stats" />

        <FilterBar v-model:search="filters.search" placeholder="Cari Reff ID, nama, atau alamat..." @reset="reset">
            <FilterSelect v-model="filters.status" :options="statuses" all-label="Semua Status" aria-label="Status" />
            <template v-if="review.date_filter">
                <FilterSelect v-model="filters.date_module" :options="moduleOptions" all-label="Tanggal semua modul" aria-label="Modul tanggal" />
                <DatePickerField v-model="filters.date_from" label="Dari tanggal" clearable :max="filters.date_to || undefined" />
                <DatePickerField v-model="filters.date_to" label="Sampai tanggal" clearable :min="filters.date_from || undefined" />
            </template>
        </FilterBar>

        <DataTable
            :columns="columns"
            :paginator="customers"
            row-key="reff_id_pelanggan"
            empty-title="Tidak ada calon pelanggan untuk direview"
            empty-description="Ubah filter atau coba lagi nanti."
            @page="goToPage"
        >
            <template #cell-customer="{ row }">
                <a :href="row.review_url" class="font-mono font-semibold text-aergas-navy hover:underline">{{ row.reff_id_pelanggan }}</a>
                <div class="text-sm text-gray-800">{{ row.nama_pelanggan ?? '-' }}</div>
                <div v-if="row.alamat" class="max-w-xs truncate text-xs text-gray-500" :title="row.alamat">{{ row.alamat }}</div>
            </template>
            <template #cell-modules="{ row }">
                <div class="flex flex-col items-start gap-1.5">
                    <ReviewModuleStatus v-for="module in row.modules" :key="module.key" :module="module" />
                </div>
            </template>
            <template #cell-aksi="{ row }">
                <v-btn :href="row.review_url" color="primary" variant="tonal" size="small" :prepend-icon="mdiClipboardCheckOutline">Review</v-btn>
            </template>
        </DataTable>
    </div>
</template>
