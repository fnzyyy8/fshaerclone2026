<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import ApprovalActions from '@/domains/approvals/components/ApprovalActions.vue';
import ExistingPhoto from '@/shared/components/photo/ExistingPhoto.vue';
import PhotoUploadField from '@/shared/components/photo/PhotoUploadField.vue';
import PhotoViewer from '@/shared/components/photo/PhotoViewer.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import LoadingSpinner from '@/shared/components/ui/LoadingSpinner.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import Pagination from '@/shared/components/ui/Pagination.vue';
import SearchInput from '@/shared/components/ui/SearchInput.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';
import { formatDate } from '@/shared/utils/format';

// Every shared component with sample data, to check how they look and behave.
// Nothing here talks to the server.

const toast = useToast();
const { confirm } = useConfirm();

// --- Table, filters, pagination (client-side sample data) ---
interface SampleRow extends Record<string, unknown> {
    id: number;
    reff_id: string;
    name: string;
    status: string;
    created_at: string;
}

const statuses = ['draft', 'ai_validation', 'tracer_review', 'cgp_review', 'completed', 'rejected'];
const allRows: SampleRow[] = Array.from({ length: 23 }, (_, i) => ({
    id: i + 1,
    reff_id: `REF${String(1000 + i)}`,
    name: `Pelanggan ${i + 1}`,
    status: statuses[i % statuses.length] ?? 'draft',
    created_at: new Date(2026, 11, 1 + (i % 5)).toISOString(),
}));

const search = ref('');
const status = ref<string | number>('');
const page = ref(1);
const perPage = 5;

const filtered = computed(() =>
    allRows.filter(
        (row) =>
            (!status.value || row.status === status.value) &&
            (!search.value || `${row.reff_id} ${row.name}`.toLowerCase().includes(search.value.toLowerCase())),
    ),
);

watch([search, status], () => {
    page.value = 1;
});

const paginator = computed(() => {
    const total = filtered.value.length;
    const from = total === 0 ? 0 : (page.value - 1) * perPage + 1;
    return {
        data: filtered.value.slice((page.value - 1) * perPage, page.value * perPage),
        current_page: page.value,
        last_page: Math.max(1, Math.ceil(total / perPage)),
        per_page: perPage,
        total,
        from,
        to: Math.min(page.value * perPage, total),
    };
});

const columns: DataTableColumn[] = [
    { key: 'reff_id', label: 'Reff ID' },
    { key: 'name', label: 'Customer' },
    { key: 'status', label: 'Status' },
    { key: 'created_at', label: 'Tanggal' },
    { key: 'actions', label: 'Aksi', class: 'text-right' },
];

const statusOptions = statuses.map((value) => ({ value, label: value.replace(/_/g, ' ') }));

async function remove(row: SampleRow): Promise<void> {
    if (await confirm({ title: 'Hapus data?', text: `Hapus ${row.reff_id}?`, confirmText: 'Hapus', variant: 'danger' })) {
        toast.success(`${row.reff_id} dihapus (contoh, tidak ada data yang berubah).`);
    }
}

// --- Modal, photo, loading ---
const modalOpen = ref(false);
const viewerOpen = ref(false);
const loading = ref(false);
const uploadFile = ref<File | null>(null);
const scanFile = ref<File | null>(null);
const sampleImage = '/assets/JARS_ICON.png';
</script>

<template>
    <Head title="Komponen" />

    <div class="space-y-8">
        <PageHeader title="Komponen Vue" subtitle="Semua komponen global dengan data contoh" back-url="/vue">
            <template #badges>
                <StatusBadge status="completed" />
                <StatusBadge status="tracer_review" />
            </template>
            <template #actions>
                <button
                    type="button"
                    class="rounded-lg bg-aergas-navy px-4 py-2 text-sm font-medium text-white hover:bg-aergas-navy-dark"
                    @click="toast.info('Tombol aksi diklik')"
                >
                    <i class="fas fa-plus mr-1"></i>Aksi
                </button>
            </template>
        </PageHeader>

        <section class="space-y-3">
            <h2 class="text-lg font-semibold text-gray-800">Toast &amp; Confirm</h2>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="rounded-lg bg-emerald-600 px-3 py-2 text-sm text-white" @click="toast.success('Data berhasil disimpan')">Success</button>
                <button type="button" class="rounded-lg bg-red-600 px-3 py-2 text-sm text-white" @click="toast.error('Gagal menyimpan data')">Error</button>
                <button type="button" class="rounded-lg bg-amber-500 px-3 py-2 text-sm text-white" @click="toast.warning('Periksa kembali isian')">Warning</button>
                <button type="button" class="rounded-lg bg-blue-600 px-3 py-2 text-sm text-white" @click="toast.info('Informasi')">Info</button>
                <button
                    type="button"
                    class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"
                    @click="confirm({ text: 'Lanjutkan proses?' }).then((ok) => toast.info(ok ? 'Dipilih: Ya' : 'Dipilih: Batal'))"
                >
                    Confirm
                </button>
                <button type="button" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" @click="modalOpen = true">
                    BaseModal
                </button>
            </div>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-semibold text-gray-800">DataTable + filter + Pagination</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <SearchInput v-model="search" placeholder="Cari Reff ID atau nama..." />
                </div>
                <FilterSelect v-model="status" :options="statusOptions" all-label="Semua Status" />
            </div>

            <DataTable :columns="columns" :rows="paginator.data" row-key="id" :loading="loading" empty-title="Data tidak ditemukan">
                <template #cell-status="{ row }">
                    <StatusBadge :status="row.status" />
                </template>
                <template #cell-created_at="{ row }">
                    {{ formatDate(row.created_at) }}
                </template>
                <template #cell-actions="{ row }">
                    <button type="button" class="rounded-sm bg-red-100 px-3 py-1.5 text-xs text-red-700 hover:bg-red-200" @click="remove(row)">
                        <i class="fas fa-trash mr-1"></i>Hapus
                    </button>
                </template>
                <template #footer>
                    <Pagination :paginator="paginator" @change="page = $event" />
                </template>
            </DataTable>

            <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                <input v-model="loading" type="checkbox" /> Tampilkan loading
            </label>
        </section>

        <section class="grid gap-6 md:grid-cols-3">
            <div class="rounded-xl border border-gray-200 bg-white">
                <EmptyState title="Belum ada data SK" description="Silakan buat SK baru untuk memulai">
                    <button type="button" class="rounded-sm bg-blue-600 px-4 py-2 text-white">Buat SK</button>
                </EmptyState>
            </div>
            <div class="flex items-center justify-center rounded-xl border border-gray-200 bg-white p-6">
                <LoadingSpinner label="Memuat data..." />
            </div>
            <div class="flex flex-wrap content-center items-center justify-center gap-2 rounded-xl border border-gray-200 bg-white p-6">
                <StatusBadge v-for="s in ['pending', 'lanjut', 'batal', 'cgp_approved', 'tracer_rejected', 'something_else']" :key="s" :status="s" />
            </div>
        </section>

        <section class="space-y-3">
            <h2 class="text-lg font-semibold text-gray-800">Foto</h2>
            <div class="grid gap-6 md:grid-cols-2">
                <PhotoUploadField v-model="uploadFile" label="Foto Pneumatic Start" field="pneumatic_start" :accept="['image/*', 'application/pdf']" />
                <PhotoUploadField v-model="scanFile" label="Scan Berita Acara" field="scan_ba" :accept="['application/pdf']" disabled />
            </div>
            <div class="grid gap-6 md:grid-cols-3">
                <ExistingPhoto
                    label="Foto lama"
                    :photo="{ photo_url: sampleImage, photo_status: 'cgp_approved', created_at: '2026-12-01T09:30:00' }"
                />
                <ExistingPhoto label="Kosong" :photo="null" />
                <div class="flex items-center justify-center rounded-xl border border-gray-200 bg-white p-6">
                    <button type="button" class="rounded-lg bg-gray-800 px-4 py-2 text-sm text-white" @click="viewerOpen = true">
                        <i class="fas fa-search-plus mr-1"></i>PhotoViewer
                    </button>
                </div>
            </div>
        </section>

        <section class="max-w-sm space-y-3">
            <h2 class="text-lg font-semibold text-gray-800">ApprovalActions</h2>
            <ApprovalActions
                @approve="(notes) => toast.success(`Approved${notes ? `: ${notes}` : ''}`)"
                @reject="(notes) => toast.error(`Rejected: ${notes}`)"
            />
        </section>
    </div>

    <BaseModal v-model:open="modalOpen" title="Contoh BaseModal">
        <p class="text-gray-600">Tutup dengan Esc, klik di luar, atau tombol.</p>
        <template #footer>
            <button type="button" class="rounded-lg bg-gray-200 px-4 py-2 text-sm" @click="modalOpen = false">Tutup</button>
        </template>
    </BaseModal>

    <PhotoViewer v-model:open="viewerOpen" :src="sampleImage" alt="Contoh foto" />
</template>
