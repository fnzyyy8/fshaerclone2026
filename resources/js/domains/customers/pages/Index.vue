<script setup lang="ts">
import {Head, router, setLayoutProps} from '@inertiajs/vue3';
import {computed, ref} from 'vue';
import CustomerListActions from '@/domains/customers/components/CustomerListActions.vue';
import CustomerRowMenu from '@/domains/customers/components/CustomerRowMenu.vue';
import DocumentPreviewModal from '@/domains/customers/components/DocumentPreviewModal.vue';
import DocumentSelectionBar from '@/domains/customers/components/DocumentSelectionBar.vue';
import SyncPreviewModal from '@/domains/customers/components/SyncPreviewModal.vue';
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
import DataTable, {type DataTableColumn} from '@/shared/components/ui/DataTable.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import Pagination from '@/shared/components/ui/Pagination.vue';
import SearchInput from '@/shared/components/ui/SearchInput.vue';
import StatCard from '@/shared/components/ui/StatCard.vue';
import {useConfirm} from '@/shared/composables/useConfirm';
import {useListFilters} from '@/shared/composables/useListFilters';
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
const {confirm} = useConfirm();
const toast = useToast();

const selection = useDocumentSelection(props.can.docTypes, () => filters);
const syncOpen = ref(false);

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
const perPageOptions = ['25', '50'].map((n) => ({value: n, label: `${n} / halaman`}));

// Quick filters set status / progress / registration date in one click.
const today = new Date().toISOString().slice(0, 10);
const quickFilters = [
    {key: 'pending', label: 'Perlu Validasi', icon: 'user-clock', set: {status: 'pending'}},
    {key: 'lanjut', label: 'Tervalidasi', icon: 'user-check', set: {status: 'lanjut'}},
    {key: 'in_progress', label: 'Dalam Proses', icon: 'tasks', set: {status: 'in_progress'}},
    {key: 'done', label: 'Selesai', icon: 'check-circle', set: {progress_status: 'done'}},
    {key: 'batal', label: 'Batal', icon: 'times-circle', set: {progress_status: 'batal'}},
    {key: 'today', label: 'Hari Ini', icon: 'calendar-day', set: {date_from: today, date_to: today}},
] as const;

function applyQuick(set: Partial<CustomerFilters>): void {
    Object.assign(filters, {status: '', progress_status: '', date_from: '', date_to: '', ...set});
}

function isQuickActive(set: Partial<CustomerFilters>): boolean {
    return Object.entries(set).every(([key, value]) => filters[key] === value);
}

function sortBy(field: string): void {
    const same = (filters.sort_by || 'created_at') === field;
    filters.sort_direction = same && filters.sort_direction === 'asc' ? 'desc' : 'asc';
    filters.sort_by = field;
}

function sortIcon(field: string): string {
    if (filters.sort_by !== field) return 'fa-sort text-gray-300';
    return filters.sort_direction === 'asc' ? 'fa-sort-up' : 'fa-sort-down';
}

const columns = computed<DataTableColumn[]>(() => [
    ...(selection.active.value ? [{key: 'select', label: '', class: 'w-10'}] : []),
    {key: 'reff', label: 'Reff ID'},
    {key: 'customer', label: 'Calon Pelanggan'},
    {key: 'contact', label: 'Kontak'},
    {key: 'status', label: 'Status'},
    {key: 'progress', label: 'Progress'},
    {key: 'coords', label: 'Koordinat'},
    {key: 'validation', label: 'Validasi'},
    {key: 'registered', label: 'Tgl Registrasi', class: 'whitespace-nowrap'},
    {key: 'actions', label: 'Actions', class: 'text-right whitespace-nowrap'},
]);

const pageSelected = computed(
    () => props.customers.data.length > 0 && props.customers.data.every((c) => selection.isSelected(c.reff_id_pelanggan)),
);

function reloadList(): void {
    router.reload({only: ['customers', 'stats']});
}

useRealtimeRefresh('customers', '.customers.changed', reloadList)

async function validate(customer: CustomerListItem): Promise<void> {
    if (!(await confirm({text: `Validasi pelanggan ${customer.nama_pelanggan}?`}))) return;
    const result = await validateCustomer(customer.reff_id_pelanggan);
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
    const result = await deleteCustomer(customer.reff_id_pelanggan);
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
                    @documents="selection.toggleMode"
                    @sync="syncOpen = true"
                    @export="exportData"
                />
            </template>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
            <StatCard label="Total Calon Pelanggan" :value="stats.total_customers" icon="users" color="blue"/>
            <StatCard label="Perlu Validasi" :value="stats.pending_validation" icon="user-clock" color="orange"/>
            <StatCard label="Tervalidasi" :value="stats.validated_customers" icon="user-check" color="green"/>
            <StatCard label="Dalam Proses" :value="stats.in_progress_customers" icon="tasks" color="purple"/>
            <StatCard label="Selesai" :value="stats.completed_customers" icon="check-circle" color="green"/>
            <StatCard label="Batal" :value="stats.cancelled_customers" icon="times-circle" color="red"/>
        </div>

        <div class="space-y-3 rounded-xl border border-gray-200 bg-white p-4 shadow-xs">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-4">
                <div class="md:col-span-2">
                    <SearchInput v-model="filters.search" placeholder="Nama, Reff ID, atau alamat..."/>
                </div>
                <FilterSelect v-model="filters.status" :options="statusOptions" all-label="Semua Status"
                              aria-label="Status"/>
                <FilterSelect v-model="filters.progress_status" :options="progressOptions" all-label="Semua Progress"
                              aria-label="Progress"/>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-for="quick in quickFilters"
                    :key="quick.key"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition-colors"
                    :class="isQuickActive(quick.set) ? 'border-aergas-orange bg-aergas-orange text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
                    @click="applyQuick(quick.set)"
                >
                    <i class="fas" :class="`fa-${quick.icon}`"></i>{{ quick.label }}
                </button>
                <button type="button"
                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs text-gray-600 hover:bg-gray-100"
                        @click="reset">
                    <i class="fas fa-undo"></i>Reset
                </button>
                <div class="ml-auto w-40">
                    <FilterSelect v-model="filters.per_page" :options="perPageOptions" all-label="15 / halaman"
                                  aria-label="Per halaman"/>
                </div>
            </div>
        </div>

        <DataTable :columns="columns" :rows="customers.data" row-key="reff_id_pelanggan"
                   empty-title="Belum ada calon pelanggan" empty-description="Coba ubah kata kunci atau filter.">
            <template #cell-select="{ row }">
                <input type="checkbox" class="rounded-sm text-aergas-orange"
                       :checked="selection.isSelected(row.reff_id_pelanggan)" @change="selection.toggle(row)"/>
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
                    <div class="mt-1 text-xs text-gray-500">{{ formatDateId(row.validated_at) }}</div>
                    <div v-if="row.validated_by_name" class="text-xs text-gray-500">by {{ row.validated_by_name }}</div>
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
                    <a :href="`/customers/${row.reff_id_pelanggan}`"
                       class="rounded-sm p-1.5 text-blue-600 hover:bg-blue-50" title="Detail Pelanggan"><i
                        class="fas fa-eye"></i></a>
                    <button v-if="can.copyWhatsapp" type="button"
                            class="rounded-sm p-1.5 text-green-600 hover:bg-green-50" title="Salin Pesan WhatsApp"
                            @click="copyWhatsapp(row)">
                        <i class="fab fa-whatsapp"></i>
                    </button>
                    <a v-if="can.edit" :href="`/customers/${row.reff_id_pelanggan}/edit`"
                       class="rounded-sm p-1.5 text-gray-600 hover:bg-gray-100" title="Edit"><i class="fas fa-edit"></i></a>
                    <CustomerRowMenu :customer="row" :can="can" @validate="validate(row)" @delete="destroy(row)"
                                     @copy-whatsapp="copyWhatsapp(row)"/>
                </div>
            </template>
            <template #footer>
                <div
                    class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 px-4 pt-3 text-sm">
                    <div class="flex items-center gap-3">
                        <span class="text-gray-600">Sort:</span>
                        <button
                            v-for="[field, label] in [['reff_id_pelanggan', 'Reff ID'], ['nama_pelanggan', 'Nama'], ['tanggal_registrasi', 'Tgl Registrasi']]"
                            :key="field" type="button" class="text-gray-700 hover:text-aergas-orange"
                            @click="sortBy(field)">
                            {{ label }} <i class="fas" :class="sortIcon(field)"></i>
                        </button>
                    </div>
                    <label v-if="selection.active.value" class="flex items-center gap-2 text-gray-700">
                        <input type="checkbox" class="rounded-sm text-aergas-orange" :checked="pageSelected"
                               @change="selection.setMany(customers.data, ($event.target as HTMLInputElement).checked)"/>
                        Pilih semua di halaman ini
                    </label>
                </div>
                <Pagination :paginator="customers" @change="goToPage"/>
            </template>
        </DataTable>
    </div>

    <DocumentSelectionBar v-if="selection.active.value" :state="selection" :allowed-types="can.docTypes"
                          @select-page="selection.setMany(customers.data, true)"/>
    <DocumentPreviewModal :state="selection"/>
    <SyncPreviewModal v-if="can.sync" v-model:open="syncOpen"/>
</template>
