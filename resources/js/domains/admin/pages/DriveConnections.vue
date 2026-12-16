<script setup lang="ts">
import { mdiCloudSync, mdiDelete, mdiDotsVertical, mdiEye, mdiLanConnect, mdiLanDisconnect, mdiPencil, mdiPlus } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { type DriveConnectionSummary, driveStatusMeta } from '@/domains/admin/types/drive';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import { useConfirm } from '@/shared/composables/useConfirm';

// /admin/drive-connections: stakeholder Google Drives that receive the final documents,
// with the row actions (detail, edit, disconnect / connect, delete).

const props = defineProps<{ connections: DriveConnectionSummary[]; contents: Record<string, string> }>();

setLayoutProps({ title: 'Koneksi Google Drive' });

const { confirm } = useConfirm();
const busyId = ref<number | null>(null);

// All connections on one page: no footer, no paging.
const paginator = computed(() => ({ data: props.connections, current_page: 1, per_page: props.connections.length || 1, total: props.connections.length }));

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Stakeholder' },
    { key: 'status', label: 'Status', class: 'whitespace-nowrap' },
    { key: 'projects', label: 'Proyek' },
    { key: 'contents', label: 'Isi Dikirim' },
    { key: 'last_checked_at', label: 'Terakhir Dites', class: 'whitespace-nowrap text-sm text-gray-500' },
    { key: 'actions', label: 'Aksi', class: 'text-right whitespace-nowrap' },
];

const base = (c: DriveConnectionSummary) => `/admin/drive-connections/${c.id}`;
const formatDate = (iso: string | null) => (iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '-');

function post(c: DriveConnectionSummary, action: string): void {
    busyId.value = c.id;
    router.post(`${base(c)}/${action}`, {}, { preserveScroll: true, onFinish: () => (busyId.value = null) });
}

async function disconnect(c: DriveConnectionSummary): Promise<void> {
    if (await confirm({ title: 'Putus koneksi?', text: `Tidak ada file yang dikirim ke Drive ${c.name} sampai disambungkan lagi. File yang sudah ada tetap di Drive stakeholder.`, confirmText: 'Putuskan', variant: 'danger' })) {
        post(c, 'disconnect');
    }
}

async function remove(c: DriveConnectionSummary): Promise<void> {
    if (await confirm({ title: 'Hapus koneksi?', text: `Koneksi ${c.name} dan tokennya dihapus. File di Drive stakeholder tidak ikut terhapus.`, confirmText: 'Hapus', variant: 'danger' })) {
        router.delete(base(c), { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="Koneksi Google Drive" />

    <div class="space-y-6">
        <PageHeader title="Koneksi Google Drive" subtitle="Drive stakeholder yang menerima dokumen final (lewat Apps Script di akun masing-masing)">
            <template #actions>
                <v-btn href="/admin/drive-connections/create" color="primary" variant="flat" :prepend-icon="mdiPlus">Tambah Koneksi</v-btn>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :paginator="paginator"
            row-key="id"
            hide-footer
            empty-title="Belum ada koneksi"
            empty-description="Tambahkan stakeholder dan email Google yang disetujui untuk mulai."
        >
            <template #cell-name="{ row }">
                <a :href="base(row)" class="font-medium text-gray-900 hover:text-blue-600">{{ row.name }}</a>
                <div class="text-xs text-gray-500">{{ row.approved_email }}</div>
            </template>
            <template #cell-status="{ row }">
                <v-chip :color="driveStatusMeta[row.status].color" size="small" variant="tonal">{{ driveStatusMeta[row.status].label }}</v-chip>
                <div v-if="row.status === 'error' && row.last_error" class="mt-1 max-w-xs text-xs text-red-600">{{ row.last_error }}</div>
            </template>
            <template #cell-projects="{ row }">
                <span class="text-sm">{{ row.projects.map((p) => p.nama_proyek).join(', ') || '-' }}</span>
            </template>
            <template #cell-contents="{ row }">
                <span class="text-sm">{{ row.contents.map((k) => contents[k] ?? k).join(', ') }}</span>
            </template>
            <template #cell-last_checked_at="{ row }">{{ formatDate(row.last_checked_at) }}</template>
            <template #cell-actions="{ row }">
                <v-menu location="bottom end" offset="4">
                    <template #activator="{ props: activator }">
                        <v-btn v-bind="activator" :icon="mdiDotsVertical" variant="text" size="small" :loading="busyId === row.id" title="Aksi" />
                    </template>
                    <v-list density="compact" min-width="180" class="action-menu">
                        <v-list-item :href="base(row)" title="Detail" :prepend-icon="mdiEye" base-color="primary" />
                        <v-list-item :href="`${base(row)}/edit`" title="Edit" :prepend-icon="mdiPencil" base-color="warning" />
                        <v-divider class="my-1 border-gray-200" opacity="1" />
                        <v-list-item title="Sinkron" :prepend-icon="mdiCloudSync" base-color="primary" :disabled="row.status !== 'active'" @click="post(row, 'sync')" />
                        <v-list-item v-if="row.status === 'active'" title="Putuskan" :prepend-icon="mdiLanDisconnect" base-color="error" @click="disconnect(row)" />
                        <v-list-item v-else title="Sambungkan" :prepend-icon="mdiLanConnect" base-color="success" :disabled="!row.webapp_url" @click="post(row, 'test')" />
                        <v-divider class="my-1 border-gray-200" opacity="1" />
                        <v-list-item title="Hapus" :prepend-icon="mdiDelete" base-color="error" @click="remove(row)" />
                    </v-list>
                </v-menu>
            </template>
        </DataTable>
    </div>
</template>

<style scoped>
.action-menu :deep(.v-list-item__prepend > .v-icon) {
    opacity: 1;
}
</style>
