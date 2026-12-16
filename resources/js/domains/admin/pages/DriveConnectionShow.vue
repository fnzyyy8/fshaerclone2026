<script setup lang="ts">
import { mdiCloudSync, mdiContentCopy, mdiDelete, mdiReplay, mdiFolderGoogleDrive, mdiKeyChange, mdiLanConnect, mdiLanDisconnect, mdiPencil, mdiRefresh } from '@mdi/js';
import { Head, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppsScriptGuide from '@/domains/admin/components/AppsScriptGuide.vue';
import { type DriveConnectionDetail, type DriveUploadSummary, driveModuleLabels, driveStatusMeta } from '@/domains/admin/types/drive';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// /admin/drive-connections/{id}: status, the Web App URL, the token and the Apps Script code
// with the guide, the actions (test, disconnect / connect, new token, delete) and the send log
// (files go out by queue once a module is approved by CGP; sync and resend failed ones here).

const props = defineProps<{ connection: DriveConnectionDetail; script: string; contents: Record<string, string>; uploads: DriveUploadSummary }>();

setLayoutProps({ title: props.connection.name });

const { confirm } = useConfirm();
const toast = useToast();
const base = `/admin/drive-connections/${props.connection.id}`;
const urlForm = useForm({ webapp_url: props.connection.webapp_url ?? '' });
const showToken = ref(false);
const busy = ref(false);

async function copy(text: string, what: string): Promise<void> {
    await navigator.clipboard.writeText(text);
    toast.success(`${what} disalin`);
}

function post(path: string): void {
    busy.value = true;
    router.post(`${base}/${path}`, {}, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

async function disconnect(): Promise<void> {
    if (await confirm({ title: 'Putus koneksi?', text: 'Tidak ada file yang dikirim ke Drive ini sampai disambungkan lagi. File yang sudah ada tetap di Drive stakeholder.', confirmText: 'Putuskan', variant: 'danger' })) post('disconnect');
}

async function regenerate(): Promise<void> {
    if (await confirm({ title: 'Buat token baru?', text: 'Token lama langsung tidak berlaku. Stakeholder harus mengganti kode Apps Script lalu koneksi dites ulang.', confirmText: 'Buat Token Baru', variant: 'danger' })) post('token');
}

async function remove(): Promise<void> {
    if (await confirm({ title: 'Hapus koneksi?', text: 'Koneksi dan tokennya dihapus. File di Drive stakeholder tidak ikut terhapus.', confirmText: 'Hapus', variant: 'danger' })) {
        router.delete(base);
    }
}

const uploadColumns: DataTableColumn[] = [
    { key: 'reff_id_pelanggan', label: 'ID Reff' },
    { key: 'module', label: 'Modul' },
    { key: 'file_name', label: 'File' },
    { key: 'status', label: 'Status' },
    { key: 'attempts', label: 'Percobaan', class: 'text-center' },
    { key: 'updated_at', label: 'Waktu', class: 'whitespace-nowrap text-sm text-gray-500' },
];
const uploadPage = computed(() => ({ data: props.uploads.recent, current_page: 1, per_page: props.uploads.recent.length || 1, total: props.uploads.recent.length }));

const formatDate = (iso: string | null) => (iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '-');
</script>

<template>
    <Head :title="connection.name" />

    <div class="space-y-6">
        <PageHeader :title="connection.name" :subtitle="connection.approved_email" back-url="/admin/drive-connections" back-label="Koneksi Google Drive">
            <template #actions>
                <v-btn :href="`${base}/edit`" variant="outlined" color="neutral" :prepend-icon="mdiPencil">Edit</v-btn>
                <v-btn variant="tonal" color="error" :prepend-icon="mdiDelete" @click="remove">Hapus</v-btn>
            </template>
        </PageHeader>

        <SectionCard title="Status Koneksi">
            <template #actions>
                <div class="flex flex-wrap items-center gap-2">
                    <v-btn v-if="connection.folder_url" :href="connection.folder_url" target="_blank" variant="text" color="success" :prepend-icon="mdiFolderGoogleDrive">Buka Folder Drive</v-btn>
                    <v-btn v-if="connection.status === 'disconnected'" color="success" variant="flat" :prepend-icon="mdiLanConnect" :loading="busy" :disabled="!connection.webapp_url" @click="post('test')">Sambungkan</v-btn>
                    <template v-else>
                        <v-btn variant="tonal" color="primary" :prepend-icon="mdiRefresh" :loading="busy" :disabled="!connection.webapp_url" @click="post('test')">Tes Ulang</v-btn>
                        <v-btn v-if="connection.status === 'active'" variant="tonal" color="error" :prepend-icon="mdiLanDisconnect" :disabled="busy" @click="disconnect">Putuskan</v-btn>
                    </template>
                </div>
            </template>
            <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 xl:grid-cols-5">
                <div>
                    <div class="text-gray-500">Status</div>
                    <v-chip :color="driveStatusMeta[connection.status].color" variant="tonal" size="small">{{ driveStatusMeta[connection.status].label }}</v-chip>
                </div>
                <div>
                    <div class="text-gray-500">Akun terhubung</div>
                    <div class="font-medium">{{ connection.connected_email ?? '-' }}</div>
                </div>
                <div>
                    <div class="text-gray-500">Terakhir dites</div>
                    <div class="font-medium">{{ formatDate(connection.last_checked_at) }}</div>
                </div>
                <div>
                    <div class="text-gray-500">Folder Drive</div>
                    <div class="font-medium">{{ connection.folder_name }}</div>
                </div>
                <div>
                    <div class="text-gray-500">Proyek</div>
                    <div class="font-medium">{{ connection.projects.map((p) => p.nama_proyek).join(', ') }}</div>
                </div>
                <div class="sm:col-span-2 xl:col-span-5">
                    <div class="text-gray-500">Isi dikirim</div>
                    <div class="font-medium">{{ connection.contents.map((k) => contents[k] ?? k).join(', ') }}</div>
                </div>
            </div>
            <v-alert v-if="connection.status === 'error' && connection.last_error" type="error" variant="tonal" density="compact" class="mt-4 text-sm">
                {{ connection.last_error }}
            </v-alert>

            <form class="mt-5 flex flex-col gap-3 md:flex-row md:items-center" @submit.prevent="urlForm.post(`${base}/connect`, { preserveScroll: true })">
                <v-text-field
                    v-model="urlForm.webapp_url"
                    label="URL Web App Apps Script"
                    placeholder="https://script.google.com/macros/s/.../exec"
                    :error-messages="urlForm.errors.webapp_url"
                    density="comfortable"
                    hide-details="auto"
                    class="flex-1"
                />
                <v-btn type="submit" color="primary" variant="flat" height="48" :prepend-icon="mdiLanConnect" :loading="urlForm.processing">Simpan &amp; Tes Koneksi</v-btn>
            </form>
        </SectionCard>

        <SectionCard title="Pengiriman Dokumen" description="Dikirim otomatis lewat antrean setelah modul di-approve Tracer lalu CGP.">
            <template #actions>
                <div class="flex flex-wrap items-center gap-2">
                <v-btn variant="tonal" color="primary" :prepend-icon="mdiCloudSync" :disabled="busy || connection.status !== 'active'" @click="post('sync')">Sinkron Ulang</v-btn>
                <v-btn variant="tonal" color="warning" :prepend-icon="mdiReplay" :disabled="busy || connection.status !== 'active' || uploads.counts.failed === 0" @click="post('retry')">
                    Kirim Ulang Gagal ({{ uploads.counts.failed }})
                </v-btn>
                </div>
            </template>
            <div class="mb-3 flex gap-4 text-sm">
                <span>Terkirim: <strong class="text-green-700">{{ uploads.counts.sent }}</strong></span>
                <span>Gagal: <strong class="text-red-600">{{ uploads.counts.failed }}</strong></span>
            </div>
            <DataTable :columns="uploadColumns" :paginator="uploadPage" row-key="id" hide-footer empty-title="Belum ada file yang dikirim">
                <template #cell-reff_id_pelanggan="{ row }"><span class="font-mono">{{ row.reff_id_pelanggan }}</span></template>
                <template #cell-module="{ row }">{{ driveModuleLabels[row.module] ?? row.module }}</template>
                <template #cell-status="{ row }">
                    <v-chip :color="row.status === 'sent' ? 'success' : row.status === 'failed' ? 'error' : 'warning'" size="x-small" variant="tonal">
                        {{ row.status === 'sent' ? 'Terkirim' : row.status === 'failed' ? 'Gagal' : 'Menunggu' }}
                    </v-chip>
                    <div v-if="row.status === 'failed' && row.error" class="mt-1 text-xs text-red-600">{{ row.error }}</div>
                </template>
                <template #cell-updated_at="{ row }">{{ formatDate(row.updated_at) }}</template>
            </DataTable>
        </SectionCard>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-5">
            <SectionCard title="Panduan Pemasangan Apps Script" class="xl:col-span-2">
                <AppsScriptGuide :email="connection.approved_email" :folder-name="connection.folder_name" has-code />
            </SectionCard>

            <SectionCard title="Token & Kode Apps Script" class="xl:col-span-3">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <v-text-field
                        :model-value="showToken ? connection.token : '•'.repeat(24)"
                        label="Token"
                        readonly
                        density="compact"
                        hide-details
                        class="min-w-64 flex-1 font-mono"
                    >
                        <template #append-inner>
                            <v-btn size="small" variant="text" @click="showToken = !showToken">{{ showToken ? 'Sembunyikan' : 'Tampilkan' }}</v-btn>
                        </template>
                    </v-text-field>
                    <v-btn variant="tonal" :prepend-icon="mdiContentCopy" @click="copy(connection.token, 'Token')">Salin Token</v-btn>
                    <v-btn variant="tonal" color="warning" :prepend-icon="mdiKeyChange" :disabled="busy" @click="regenerate">Buat Token Baru</v-btn>
                </div>

                <div class="mb-2 flex items-center justify-between">
                    <span class="text-sm font-medium text-gray-700">Kode Apps Script (Code.gs) — token sudah terisi</span>
                    <v-btn color="primary" variant="flat" size="small" :prepend-icon="mdiContentCopy" @click="copy(script, 'Kode Apps Script')">Salin Kode</v-btn>
                </div>
                <pre class="max-h-96 overflow-auto rounded-lg bg-gray-900 p-4 text-xs leading-relaxed text-gray-100"><code>{{ script }}</code></pre>
            </SectionCard>
        </div>
    </div>
</template>
