<script setup lang="ts">
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// Progress dialog of the Evidence import. Cannot be closed while running.

const props = defineProps<{
    running: boolean;
    percent: number;
    step: string;
    mode: string;
    error: string;
    counts: { success: number; skipped: number; failed: number } | null;
}>();

const open = defineModel<boolean>('open', { required: true });

function barClass(): string {
    if (props.error) return 'bg-red-600';
    if (props.percent < 30) return 'bg-blue-600';
    if (props.percent < 70) return 'bg-indigo-600';
    return 'bg-green-600';
}
</script>

<template>
    <BaseModal v-model:open="open" :dismissible="!running" size="md">
        <div class="mb-4 flex items-center gap-3">
            <div v-if="running" class="h-8 w-8 animate-spin rounded-full border-b-2 border-blue-600"></div>
            <div v-else class="flex h-8 w-8 items-center justify-center rounded-full" :class="error ? 'bg-red-500' : 'bg-green-500'">
                <i class="fas text-white" :class="error ? 'fa-times' : 'fa-check'"></i>
            </div>
            <div>
                <h3 class="text-lg font-semibold text-gray-900">{{ running ? 'Memproses Import...' : error ? 'Import Gagal' : 'Import Berhasil!' }}</h3>
                <p class="text-sm text-gray-500">{{ mode === 'dry-run' ? 'Mode: Validasi (Dry-run)' : 'Mode: Upload (Commit)' }}</p>
            </div>
        </div>

        <div class="mb-4">
            <div class="mb-2 flex justify-between text-sm text-gray-600">
                <span>{{ step }}</span><span>{{ Math.floor(percent) }}%</span>
            </div>
            <div class="h-3 w-full overflow-hidden rounded-full bg-gray-200">
                <div class="h-3 rounded-full transition-all duration-300" :class="barClass()" :style="{ width: `${percent}%` }"></div>
            </div>
        </div>

        <div v-if="counts" class="mb-4 grid grid-cols-3 gap-2 text-center text-xs">
            <div class="rounded-sm bg-green-50 p-2 text-green-700"><div class="font-semibold">{{ counts.success }}</div>Berhasil</div>
            <div class="rounded-sm bg-yellow-50 p-2 text-yellow-700"><div class="font-semibold">{{ counts.skipped }}</div>Diskip</div>
            <div class="rounded-sm bg-red-50 p-2 text-red-700"><div class="font-semibold">{{ counts.failed }}</div>Gagal</div>
        </div>

        <p class="rounded-lg p-3 text-xs" :class="error ? 'bg-red-50 text-red-800' : 'bg-blue-50 text-blue-800'">
            <i class="fas mr-1" :class="error ? 'fa-times-circle' : 'fa-info-circle'"></i>
            {{ error || (running ? 'Mohon tunggu hingga proses selesai...' : 'Hasil lengkap tampil di bawah form.') }}
        </p>

        <button
            v-if="!running"
            type="button"
            class="mt-4 w-full rounded-lg bg-blue-600 px-4 py-3 font-semibold text-white hover:bg-blue-700"
            @click="open = false"
        >
            Tutup
        </button>
    </BaseModal>
</template>
