<script setup lang="ts">
import { mdiAccountCheck, mdiAccountClock, mdiAccountGroup, mdiCheckCircle, mdiCloseCircle, mdiFormatListChecks } from '@mdi/js';
import {Head, router, setLayoutProps} from '@inertiajs/vue3';
import {computed, ref} from 'vue';
import CustomerListActions from '@/domains/customers/components/CustomerListActions.vue';
import CustomerRowMenu from '@/domains/customers/components/CustomerRowMenu.vue';
import AdvancedDownloadDialog from '@/domains/customers/components/AdvancedDownloadDialog.vue';
import DocumentPreviewModal from '@/domains/customers/components/DocumentPreviewModal.vue';
import DocumentSelectionBar from '@/domains/customers/components/DocumentSelectionBar.vue';
import {useDocumentSelection} from '@/domains/customers/composables/useDocumentSelection';
import {deleteCustomer, validateCustomer} from '@/domains/customers/services/customerApi';
import type {
    CustomerFilters,
    CustomerListItem,
    CustomerPermissions,
    CustomerStats
} from '@/domains/customers/types/customer';
import {
    customerStatusClass,
    formatDateId,
    formatReffId,
    jenisLabel,
    moduleBadge
} from '@/domains/customers/utils/customer-format';
import {buildWhatsappMessage, copyText} from '@/domains/customers/utils/whatsapp-message';
import DataTable, {type DataTableColumn, type DataTableSort} from '@/shared/components/ui/DataTable.vue';
import FilterBar from '@/shared/components/ui/FilterBar.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import StatCard from '@/shared/components/ui/StatCard.vue';
import {useConfirm} from '@/shared/composables/useConfirm';
import {useListFilters} from '@/shared/composables/useListFilters';
import {usePageLoading} from '@/shared/composables/usePageLoading';
import {useToast} from '@/shared/composables/useToast';
import type {Paginator} from '@/shared/types/pagination';
import {useRealtimeRefresh} from "@/shared/composables/useRealtimeRefresh.ts";

// /customers — was resources/views/customers/index.blade.php.
// Filters, sorting and page live in the URL (useListFilters), so "Back" from a
// detail page restores the list without the old sessionStorage code.

const props = defineProps<{
    customers: Paginator<CustomerListItem>;
    stats: CustomerStats;
    filters: Partial<CustomerFilters>;
    can: CustomerPermissions;
}>();

setLayoutProps({title: 'Data Calon Pelanggan'});

const defaults: CustomerFilters = {
    search: '',
    status: '',
    progress_status: '',
    date_from: '',
    date_to: '',
    sort_by: '',
    sort_direction: '',
    per_page: ''
};
const {filters, goToPage, reset} = useListFilters<CustomerFilters>('/customers', defaults, props.filters, 500);
// Menus wait while the list loads or an action runs (usePageLoading).
const {loading, track} = usePageLoading();
const {confirm} = useConfirm();
const toast = useToast();

const selection = useDocumentSelection(props.can.docTypes, () => filters);
const advancedOpen = ref(false);
// Only customers with a module approved by Tracer then CGP have documents to download.
const downloadableRows = computed(() => props.customers.data.filter((c) => c.downloadable));

const statusOptions = [
    {value: 'pending', label: 'Pending'},
    {value: 'lanjut', label: 'Lanjut'},
    {value: 'in_progress', label: 'In Progress'},
    {value: 'batal', label: 'Batal'},
];
const progressOptions = [
    {value: 'validasi', label: 'Validasi'},
    {value: 'sk', label: 'SK'},
    {value: 'sr', label: 'SR'},
    {value: 'gas_in', label: 'Gas In'},
    {value: 'done', label: 'Done'},
    {value: 'batal', label: 'Batal'},
];

// Sort and rows per page come from the table's column headers and footer.
function applySort(sort: DataTableSort): void {
    filters.sort_by = sort.by;
    filters.sort_direction = sort.direction;
}

function applyPerPage(perPage: number): void {
    filters.per_page = perPage === 5 ? '' : String(perPage);
}

const columns = computed<DataTableColumn[]>(() => [
    ...(selection.active.value ? [{key: 'select', label: '', class: 'w-10'}] : []),
    {key: 'reff', label: 'Reff ID', sortKey: 'reff_id_pelanggan'},
    {key: 'customer', label: 'Calon Pelanggan', sortKey: 'nama_pelanggan'},
    {key: 'contact', label: 'Kontak'},
    {key: 'status', label: 'Status'},
    {key: 'progress', label: 'Progress'},
    {key: 'coords', label: 'Koordinat'},
    {key: 'validation', label: 'Validasi'},
    {key: 'registered', label: 'Tgl Registrasi', class: 'whitespace-nowrap', sortKey: 'tanggal_registrasi'},
    {key: 'actions', label: 'Actions', class: 'text-right whitespace-nowrap'},
]);

const pageSelected = computed(
    () => downloadableRows.value.length > 0 && downloadableRows.value.every((c) => selection.isSelected(c.reff_id_pelanggan)),
);

function reloadList(): void {
    router.reload({only: ['customers', 'stats']});
}

useRealtimeRefresh('customers', '.customers.changed', reloadList)

async function validate(customer: CustomerListItem): Promise<void> {
    if (!(await confirm({text: `Validasi pelanggan ${customer.nama_pelanggan}?`}))) return;
    const result = await track(() => validateCustomer(customer.reff_id_pelanggan));
    if (result.success) {
        toast.success('Pelanggan berhasil divalidasi');
        reloadList();
    } else {
        toast.error(result.message ?? 'Gagal memvalidasi pelanggan');
    }
}

async function destroy(customer: CustomerListItem): Promise<void> {
    const name = customer.nama_pelanggan || customer.reff_id_pelanggan;
    const ok = await confirm({
        title: 'Hapus Calon Pelanggan?',
        text: `Data calon pelanggan "${name}" (${customer.reff_id_pelanggan}) beserta data SK/SR/Gas In, foto, dan tanda tangan terkait akan dihapus permanen. Tindakan ini tidak dapat dibatalkan.`,
        confirmText: 'Ya, Hapus',
        variant: 'danger',
    });
    if (!ok) return;
    const result = await track(() => deleteCustomer(customer.reff_id_pelanggan));
    if (result.success) {
        toast.success(result.message ?? 'Calon pelanggan berhasil dihapus.');
        reloadList();
    } else {
        toast.error(result.message ?? 'Gagal menghapus calon pelanggan.');
    }
}

async function copyWhatsapp(customer: CustomerListItem): Promise<void> {
    try {
        await copyText(buildWhatsappMessage(customer));
        toast.success('Pesan WhatsApp berhasil disalin! Tinggal paste di WhatsApp.');
    } catch {
        toast.error('Gagal menyalin pesan WhatsApp.');
    }
}

function exportData(): void {
    const params = new URLSearchParams(Object.entries(filters).filter(([, v]) => v) as [string, string][]);
    window.location.href = `/customers/export?${params}`;
}
</script>

<template>
    <Head title="Data Calon Pelanggan"/>

    <div class="space-y-6" :class="{ 'pb-24': selection.active.value }">
        <PageHeader title="Data Calon Pelanggan" subtitle="Kelola data calon pelanggan gas JARS">
            <template #actions>
                <CustomerListActions
                    :can="can"
                    :selecting="selection.active.value"
                    :disabled="loading"
                    @documents="selection.toggleMode"
                    @export="exportData"
                />
            </template>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
            <StatCard label="Total Calon Pelanggan" :value="stats.total_customers" :icon="mdiAccountGroup" color="blue"/>
            <StatCard label="Perlu Validasi" :value="stats.pending_validation" :icon="mdiAccountClock" color="orange"/>
            <StatCard label="Tervalidasi" :value="stats.validated_customers" :icon="mdiAccountCheck" color="green"/>
            <StatCard label="Dalam Proses" :value="stats.in_progress_customers" :icon="mdiFormatListChecks" color="purple"/>
            <StatCard label="Selesai" :value="stats.completed_customers" :icon="mdiCheckCircle" color="green"/>
            <StatCard label="Batal" :value="stats.cancelled_customers" :icon="mdiCloseCircle" color="red"/>
        </div>

        <FilterBar v-model:search="filters.search" placeholder="Nama, Reff ID, atau alamat..." @reset="reset">
            <FilterSelect v-model="filters.status" :options="statusOptions" all-label="Semua Status" aria-label="Status"/>
            <FilterSelect v-model="filters.progress_status" :options="progressOptions" all-label="Semua Progress"
                          aria-label="Progress"/>
        </FilterBar>

        <DataTable :columns="columns" :paginator="customers" row-key="reff_id_pelanggan" :loading="loading"
                   :sort="{by: filters.sort_by, direction: filters.sort_direction}"
                   :per-page-options="[5, 15, 25, 50]"
                   @page="goToPage" @sort="applySort" @per-page="applyPerPage"
                   empty-title="Belum ada calon pelanggan" empty-description="Coba ubah kata kunci atau filter.">
            <template #cell-select="{ row }">
                <v-checkbox-btn :model-value="selection.isSelected(row.reff_id_pelanggan)" color="primary" density="compact"
                                :disabled="!row.downloadable"
                                :title="row.downloadable ? undefined : 'Belum ada modul yang di-approve Tracer lalu CGP'"
                                @update:model-value="selection.toggle(row)"/>
            </template>
            <template #cell-reff="{ row }">
                <div class="font-mono text-sm font-semibold text-aergas-navy">{{
                        formatReffId(row.reff_id_pelanggan)
                    }}
                </div>
                <div v-if="formatReffId(row.reff_id_pelanggan) !== row.reff_id_pelanggan" class="text-xs text-gray-400">
                    Original: {{ row.reff_id_pelanggan }}
                </div>
            </template>
            <template #cell-customer="{ row }">
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-linear-to-br from-aergas-navy to-aergas-orange text-sm font-medium text-white">
                        {{ (row.nama_pelanggan || 'U').charAt(0).toUpperCase() }}
                    </div>
                    <div>
                        <div class="text-sm font-medium text-gray-900">{{ row.nama_pelanggan }}</div>
                        <div class="text-xs text-gray-500">{{ jenisLabel(row.jenis_pelanggan) }}</div>
                    </div>
                </div>
            </template>
            <template #cell-contact="{ row }">
                <div class="text-sm text-gray-900">{{ row.no_telepon || '-' }}</div>
                <div class="text-xs text-gray-500">{{ row.kelurahan || 'Belum diisi' }}</div>
            </template>
            <template #cell-status="{ row }">
                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium capitalize"
                      :class="customerStatusClass(row.status)">{{ row.status || 'unknown' }}</span>
            </template>
            <template #cell-progress="{ row }">
                <div class="space-y-0.5 text-xs">
                    <div
                        v-for="[label, module] in [['SK', row.sk_data], ['SR', row.sr_data], ['Gas In', row.gas_in_data]] as const"
                        :key="label" class="flex items-center gap-1">
                        <span class="w-11 text-gray-500">{{ label }}:</span>
                        <span class="rounded-sm px-1.5" :class="moduleBadge(module).class">{{
                                moduleBadge(module).label
                            }}</span>
                    </div>
                </div>
            </template>
            <template #cell-coords="{ row }">
                <template v-if="row.latitude && row.longitude">
                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-800">Ada</span>
                    <div class="mt-1 font-mono text-[11px] text-gray-500">{{ row.latitude }}, {{ row.longitude }}</div>
                </template>
                <span v-else class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500">Belum ada</span>
            </template>
            <template #cell-validation="{ row }">
                <template v-if="row.validated_at">
                    <span class="rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-800">Validated</span>
                    <div v-if="row.validated_by_name" class="mt-1 text-xs text-gray-500">by {{ row.validated_by_name }}</div>
                </template>
                <span v-else-if="row.status === 'pending'"
                      class="rounded-full bg-yellow-100 px-2 py-0.5 text-xs text-yellow-800">Menunggu Validasi</span>
                <span v-else-if="row.status === 'batal'"
                      class="rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800">Ditolak</span>
            </template>
            <template #cell-registered="{ row }">
                <span class="text-sm text-gray-600">{{ formatDateId(row.tanggal_registrasi) }}</span>
            </template>
            <template #cell-actions="{ row }">
                <div class="inline-flex items-center gap-1">
                    <CustomerRowMenu :customer="row" :can="can" :disabled="loading" @validate="validate(row)" @delete="destroy(row)"
                                     @copy-whatsapp="copyWhatsapp(row)"/>
                </div>
            </template>
            <template #head-select>
                <v-checkbox-btn :model-value="pageSelected" color="primary" density="compact" aria-label="Pilih semua di halaman ini"
                                @update:model-value="(checked) => selection.setMany(downloadableRows, !!checked)"/>
            </template>
        </DataTable>
    </div>

    <DocumentSelectionBar v-if="selection.active.value" :state="selection" :allowed-types="can.docTypes" :can-advanced="can.download"
                          :disabled="loading"
                          @select-page="selection.setMany(downloadableRows, true)" @advanced="advancedOpen = true"/>
    <AdvancedDownloadDialog v-if="can.download" v-model:open="advancedOpen" :ids="selection.ids.value"
                            :doc-types="can.docTypes" :photo-options="can.photoOptions"/>
    <DocumentPreviewModal :state="selection"/>
</template>
