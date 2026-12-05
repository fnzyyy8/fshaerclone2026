<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { fetchSyncPreview } from '@/domains/customers/services/customerApi';
import type { SyncPreview, SyncRow } from '@/domains/customers/types/customer';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// "Konfigurasi" dialog: compares the Google Sheet with the database and,
// after confirmation, posts the changes to /customers/sync-process.

const open = defineModel<boolean>('open', { required: true });

const toast = useToast();
const { confirm } = useConfirm();
const loading = ref(false);
const processing = ref(false);
const data = ref<SyncPreview | null>(null);
type Tab = 'new' | 'updated' | 'reff_changed' | 'unchanged' | 'deleted' | 'warning';
const tab = ref<Tab>('new');

watch(open, async (isOpen) => {
    if (!isOpen) return;
    loading.value = true;
    data.value = null;
    const result = await fetchSyncPreview();
    loading.value = false;
    if (result.error || (result as { success?: boolean }).success === false) {
        toast.error(`Gagal memuat data sync: ${result.error ?? (result as { message?: string }).message ?? ''}`);
        open.value = false;
        return;
    }
    data.value = result;
});

const tabs = computed(() => {
    const d = data.value;
    return [
        { key: 'new' as const, label: 'Data Baru', count: d?.new.length ?? 0, class: 'text-green-700' },
        { key: 'updated' as const, label: 'Diupdate', count: d?.updated.length ?? 0, class: 'text-blue-700' },
        { key: 'reff_changed' as const, label: 'Reff ID Berubah', count: d?.reff_id_changed?.length ?? 0, class: 'text-purple-700' },
        { key: 'unchanged' as const, label: 'Tidak Berubah', count: d?.unchanged.length ?? 0, class: 'text-gray-700' },
        { key: 'deleted' as const, label: 'Akan Dihapus', count: d?.deleted?.length ?? 0, class: 'text-red-700' },
        { key: 'warning' as const, label: 'Dihapus (ada progress)', count: d?.deleted_with_progress?.length ?? 0, class: 'text-orange-700' },
    ];
});

const simpleRows = computed<SyncRow[]>(() => {
    const d = data.value;
    if (!d) return [];
    return { new: d.new, unchanged: d.unchanged, deleted: d.deleted ?? [], warning: d.deleted_with_progress ?? [] }[tab.value as 'new'] ?? [];
});

const hasChanges = computed(() => {
    const d = data.value;
    return !!d && (d.new.length > 0 || d.updated.length > 0 || (d.deleted?.length ?? 0) > 0 || (d.reff_id_changed?.length ?? 0) > 0);
});

async function process(): Promise<void> {
    const d = data.value;
    if (!d || !hasChanges.value) return;
    const lines = [
        d.new.length && `menambah ${d.new.length} data baru`,
        d.updated.length && `mengupdate ${d.updated.length} data`,
        d.reff_id_changed?.length && `migrasi ${d.reff_id_changed.length} Reff ID`,
        d.deleted?.length && `menghapus ${d.deleted.length} data`,
    ].filter(Boolean);
    if (!(await confirm({ title: 'Proses sinkronisasi?', text: `Anda akan ${lines.join(', ')}. Lanjutkan?`, confirmText: 'Proses' }))) return;

    router.post(
        '/customers/sync-process',
        {
            sync_data: [...d.new, ...d.updated.map((u) => u.data)].map((row) => JSON.stringify(row)),
            delete_data: (d.deleted ?? []).map((row) => row.reff_id_pelanggan ?? ''),
            reff_id_change_data: (d.reff_id_changed ?? []).map((row) => JSON.stringify(row)),
        },
        {
            onStart: () => (processing.value = true),
            onFinish: () => (processing.value = false),
            onSuccess: () => (open.value = false),
        },
    );
}

const th = 'px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase';
const td = 'px-3 py-2 text-sm text-gray-700';
</script>

<template>
    <BaseModal v-model:open="open" title="Preview Data Synchronization" size="xl" full-height>
        <div v-if="loading" class="flex flex-1 items-center justify-center p-10 text-gray-600">
            <i class="fas fa-spinner mr-2 animate-spin"></i>Mengambil data dari Google Sheet...
        </div>
        <div v-else-if="data" class="flex min-h-0 flex-1 flex-col">
            <div class="grid shrink-0 grid-cols-3 gap-2 border-b border-gray-200 p-4 md:grid-cols-6">
                <button
                    v-for="t in tabs"
                    :key="t.key"
                    type="button"
                    class="rounded-lg border p-2 text-center"
                    :class="tab === t.key ? 'border-aergas-orange bg-aergas-orange/5' : 'border-gray-200 hover:bg-gray-50'"
                    @click="tab = t.key"
                >
                    <div class="text-xl font-bold" :class="t.class">{{ t.count }}</div>
                    <div class="text-xs text-gray-600">{{ t.label }}</div>
                </button>
            </div>
            <div class="min-h-0 flex-1 overflow-auto">
                <table v-if="tab === 'updated'" class="min-w-full divide-y divide-gray-200">
                    <thead class="sticky top-0 bg-gray-50"><tr><th :class="th">No</th><th :class="th">Reff ID</th><th :class="th">Nama</th><th :class="th">Perubahan</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="(item, i) in data.updated" :key="i">
                            <td :class="td">{{ i + 1 }}</td>
                            <td :class="[td, 'font-mono']">{{ item.data?.reff_id_pelanggan || '-' }}</td>
                            <td :class="td">{{ item.data?.nama_pelanggan || '-' }}</td>
                            <td :class="td">
                                <div v-for="(diff, field) in item.differences" :key="field" class="text-xs">
                                    <span class="font-semibold">{{ field }}:</span>
                                    <span class="text-red-600 line-through">{{ diff.old || '(kosong)' }}</span> →
                                    <span class="text-green-700">{{ diff.new || '(kosong)' }}</span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table v-else-if="tab === 'reff_changed'" class="min-w-full divide-y divide-gray-200">
                    <thead class="sticky top-0 bg-gray-50"><tr><th :class="th">No</th><th :class="th">Nama</th><th :class="th">Reff ID Lama</th><th :class="th">Reff ID Baru</th><th :class="th">Progress</th></tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="(item, i) in data.reff_id_changed ?? []" :key="i">
                            <td :class="td">{{ i + 1 }}</td>
                            <td :class="td">{{ item.nama_pelanggan || '-' }}</td>
                            <td :class="[td, 'font-mono text-red-600']">{{ item.old_reff_id }}</td>
                            <td :class="[td, 'font-mono text-green-700']">{{ item.new_reff_id }}</td>
                            <td :class="td">{{ item.progress_status || 'validasi' }}</td>
                        </tr>
                    </tbody>
                </table>
                <table v-else class="min-w-full divide-y divide-gray-200">
                    <thead class="sticky top-0 bg-gray-50">
                        <tr>
                            <th :class="th">No</th><th :class="th">Reff ID</th><th :class="th">Nama</th><th :class="th">Alamat</th>
                            <th :class="th">{{ tab === 'deleted' || tab === 'warning' ? 'Progress' : 'No. Telepon' }}</th>
                            <th v-if="tab === 'new'" :class="th">Kelurahan</th><th v-if="tab === 'new'" :class="th">RT/RW</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="(item, i) in simpleRows" :key="i">
                            <td :class="td">{{ i + 1 }}</td>
                            <td :class="[td, 'font-mono']">{{ item.reff_id_pelanggan || '-' }}</td>
                            <td :class="td">{{ item.nama_pelanggan || '-' }}</td>
                            <td :class="td">{{ item.alamat || '-' }}</td>
                            <td :class="td">{{ (tab === 'deleted' || tab === 'warning' ? item.progress_status : item.no_telepon) || '-' }}</td>
                            <td v-if="tab === 'new'" :class="td">{{ item.kelurahan || '-' }}</td>
                            <td v-if="tab === 'new'" :class="td">{{ item.rt || '-' }}/{{ item.rw || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="tabs.find((t) => t.key === tab)?.count === 0" class="p-8 text-center text-sm text-gray-500">Tidak ada data</p>
            </div>
        </div>

        <template #footer>
            <button type="button" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm text-gray-700 hover:bg-gray-50" @click="open = false">Tutup</button>
            <button
                type="button"
                :disabled="!hasChanges || processing"
                class="rounded-lg bg-aergas-orange px-4 py-2 text-sm font-medium text-white hover:bg-aergas-orange/90 disabled:opacity-50"
                @click="process"
            >
                <i class="fas mr-1" :class="processing ? 'fa-spinner animate-spin' : 'fa-sync-alt'"></i>Proses Sinkronisasi
            </button>
        </template>
    </BaseModal>
</template>
