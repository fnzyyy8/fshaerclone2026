<script setup lang="ts">
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import { ref } from 'vue';
import SheetSyncSettingsForm from '@/domains/admin/components/SheetSyncSettingsForm.vue';
import type { SheetSyncSettings } from '@/domains/admin/types/sync-sheets';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// /admin/sync-sheets — was resources/views/admin/sync-sheets/index.blade.php.

const props = defineProps<{ serviceAccountEmail: string | null; statusMessage: string | null; settings: SheetSyncSettings }>();

setLayoutProps({ title: 'Sinkronisasi Google Sheets' });

const { confirm } = useConfirm();
const toast = useToast();
const syncing = ref(false);

async function runSync(): Promise<void> {
    if (!(await confirm({ title: 'Sinkronisasi Manual', text: 'Jalankan proses Sinkronisasi Manual secara instan sekarang?', confirmText: 'Jalankan' }))) return;
    router.post('/admin/sync-sheets/sync', {}, { preserveScroll: true, onStart: () => (syncing.value = true), onFinish: () => (syncing.value = false) });
}

async function copyEmail(): Promise<void> {
    if (!props.serviceAccountEmail) return;
    await navigator.clipboard.writeText(props.serviceAccountEmail);
    toast.success('Email service account disalin.');
}
</script>

<template>
    <Head title="Pengaturan Sinkronisasi Google Sheets" />

    <div class="space-y-6">
        <div class="flex items-center gap-4 rounded-xl bg-linear-to-r from-blue-600 to-cyan-600 p-6 text-white shadow-lg">
            <div class="rounded-lg bg-white/20 p-3 backdrop-blur-xs"><i class="fas fa-cogs text-2xl"></i></div>
            <div>
                <h1 class="text-2xl font-bold">Sinkronisasi & Pengaturan Otomatisasi</h1>
                <p class="mt-1 text-blue-100">Konfigurasikan sinkronisasi latar belakang Google Sheets</p>
            </div>
        </div>

        <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-3">
            <div class="flex flex-col gap-6">
                <div class="flex flex-1 flex-col overflow-hidden rounded-xl border border-gray-100 bg-white shadow-lg">
                    <div class="flex items-center gap-3 border-b border-gray-100 px-6 pt-5 pb-3">
                        <div class="rounded-lg bg-emerald-100 p-2"><i class="fas fa-play-circle text-lg text-emerald-600"></i></div>
                        <h2 class="text-lg font-bold text-gray-800">Sinkronisasi Manual</h2>
                    </div>
                    <div class="flex flex-1 flex-col justify-between gap-4 p-6">
                        <p class="text-sm text-gray-600">
                            Status Sinkronisasi Otomatis Terakhir:
                            <span class="mt-1 block rounded-sm bg-gray-100 p-1 font-mono text-xs text-gray-800">
                                <i class="fas fa-clock mr-1 text-gray-400"></i> {{ statusMessage ?? 'Belum ada data' }}
                            </span>
                        </p>
                        <div>
                            <button
                                type="button"
                                :disabled="!serviceAccountEmail || syncing"
                                class="flex w-full items-center justify-center gap-2 rounded-lg bg-linear-to-r from-emerald-500 to-emerald-600 py-3 font-semibold text-white shadow-md hover:from-emerald-600 hover:to-emerald-700 disabled:cursor-not-allowed disabled:opacity-75"
                                @click="runSync"
                            >
                                <i class="fas" :class="syncing ? 'fa-circle-notch fa-spin' : 'fa-sync'"></i>
                                <span>{{ syncing ? 'Memproses...' : 'Jalankan Manual Sekarang' }}</span>
                            </button>
                            <p v-if="!settings.spreadsheet_id" class="mt-3 text-center text-xs text-red-500">
                                <i class="fas fa-exclamation-circle"></i> Simpan pengaturan terlebih dahulu untuk mengaktifkan manual sync.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex flex-1 flex-col overflow-hidden rounded-xl border border-gray-100 bg-white shadow-lg">
                    <div class="flex items-center gap-3 border-b border-gray-100 px-6 pt-5 pb-3">
                        <div class="rounded-lg bg-gray-100 p-2"><i class="fas fa-robot text-lg text-gray-600"></i></div>
                        <h2 class="text-lg font-bold text-gray-800">Akses Service Account</h2>
                    </div>
                    <div class="p-6">
                        <p class="mb-3 text-sm text-gray-600">Pastikan email berikut memiliki akses <strong>Editor</strong> pada Google Sheet target Anda:</p>
                        <div class="flex items-center gap-2">
                            <div class="flex-1 rounded-sm border border-gray-300 bg-gray-50 px-2 py-2 font-mono text-[11px] break-all text-gray-700 select-all">
                                {{ serviceAccountEmail ?? 'Service Account Error' }}
                            </div>
                            <button type="button" title="Copy" class="rounded-sm bg-gray-200 px-3 py-2 text-gray-700 hover:bg-gray-300" @click="copyEmail"><i class="fas fa-copy"></i></button>
                        </div>
                    </div>
                </div>
            </div>

            <SheetSyncSettingsForm :settings="settings" />
        </div>

        <div v-if="syncing" class="fixed inset-0 z-10000 flex items-center justify-center bg-white/95 backdrop-blur-sm">
            <div class="text-center">
                <i class="fas fa-circle-notch fa-spin mb-4 text-5xl text-blue-600"></i>
                <h3 class="mb-1 text-xl font-bold text-gray-800">Sedang Sinkronisasi...</h3>
                <p class="text-gray-600">Mohon jangan tutup halaman ini.</p>
                <p class="mt-2 animate-pulse text-sm text-blue-500"><i class="fas fa-info-circle mr-1"></i> Data besar mungkin butuh 1-2 menit</p>
            </div>
        </div>
    </div>
</template>
