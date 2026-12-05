<script setup lang="ts">
import { computed } from 'vue';
import type { OfficerTask } from '@/domains/tasks/types/task';
import PdfPagesViewer from '@/shared/components/pdf/PdfPagesViewer.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// PDF preview of one task, with "include in signing" and "sign this one".

const props = defineProps<{ task: OfficerTask | null; hasSignature: boolean; signing: boolean }>();
const emit = defineEmits<{ close: []; sign: [id: number] }>();

const selected = defineModel<number[]>('selected', { required: true });

const open = computed({
    get: () => props.task !== null,
    set: (value) => value || emit('close'),
});

// Re-render after signing: the PDF now carries the officer's signature.
const reloadKey = computed(() => (props.task?.officer_signed ? 1 : 0));
</script>

<template>
    <BaseModal v-model:open="open" size="xl" full-height :title="task ? `${task.ba_label} — ${task.nama_pelanggan}` : 'Preview Dokumen'">
        <template #header>
            <div class="flex shrink-0 items-center justify-between gap-3 bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-3 text-white sm:px-5 sm:py-3.5">
                <div class="min-w-0 flex-1">
                    <h3 class="flex items-center gap-2 truncate text-sm font-semibold sm:text-base">
                        <i class="fas fa-file-pdf"></i>{{ task ? `${task.ba_label} — ${task.nama_pelanggan}` : 'Preview Dokumen' }}
                    </h3>
                    <p v-if="task" class="mt-0.5 truncate text-xs text-white/90">Reff ID: {{ task.reff_id_pelanggan }} • Fungsi: {{ task.function_label }}</p>
                </div>
                <a v-if="task" :href="task.preview_url" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-lg bg-white/15 px-2.5 py-1.5 text-xs font-medium hover:bg-white/25">
                    <i class="fas fa-external-link-alt"></i><span class="hidden sm:inline">Tab Baru</span>
                </a>
                <button type="button" class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/15 hover:bg-white/25" aria-label="Tutup" @click="emit('close')">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </template>

        <PdfPagesViewer :src="task?.preview_url ?? null" :reload-key="reloadKey" />

        <template #footer>
            <div v-if="task" class="flex w-full flex-col justify-between gap-2.5 sm:flex-row sm:items-center">
                <label v-if="!task.officer_signed" class="inline-flex cursor-pointer items-center gap-2 text-xs text-gray-700 select-none sm:text-sm">
                    <input v-model="selected" type="checkbox" :value="task.id" class="h-4 w-4 cursor-pointer rounded-sm accent-[#049BD5]" />
                    <span>Sertakan dokumen ini saat tanda tangan otomatis</span>
                </label>
                <div v-else class="flex items-center gap-1.5 text-xs font-medium text-emerald-700 sm:text-sm">
                    <i class="fas fa-check-circle"></i><span>Sudah ditandatangani pada {{ task.officer_signed_at_formatted }}</span>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-xs font-medium text-gray-700 hover:bg-gray-100 sm:text-sm" @click="emit('close')">Tutup</button>
                    <button
                        v-if="!task.officer_signed"
                        type="button"
                        :disabled="!hasSignature || signing"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-2 text-xs font-semibold text-white hover:shadow-sm disabled:opacity-50 sm:text-sm"
                        @click="emit('sign', task.id)"
                    >
                        <i class="fas" :class="signing ? 'fa-spinner fa-spin' : 'fa-signature'"></i><span>Tandatangani Dokumen Ini</span>
                    </button>
                </div>
            </div>
        </template>
    </BaseModal>
</template>
