<script setup lang="ts">
import { mdiClose } from '@mdi/js';
import { computed } from 'vue';
import type { OfficerTask } from '@/domains/tasks/types/task';
import PdfPagesViewer from '@/shared/components/pdf/PdfPagesViewer.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import { pdfTabUrl } from '@/shared/utils/pdf-tab';

// PDF preview of one task, with "include in signing" and "sign this one".

const props = defineProps<{ task: OfficerTask | null; signing: boolean }>();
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
                <v-btn v-if="task" :href="pdfTabUrl(task.preview_url)" target="_blank" rel="noopener" color="white" variant="tonal" size="small">
                    <i class="fas fa-external-link-alt"></i><span class="ml-1.5 hidden sm:inline">Tab Baru</span>
                </v-btn>
                <v-btn :icon="mdiClose" color="white" variant="text" size="small" aria-label="Tutup" @click="emit('close')" />
            </div>
        </template>

        <PdfPagesViewer :src="task?.preview_url ?? null" :reload-key="reloadKey" />

        <template #footer>
            <div v-if="task" class="flex w-full flex-col justify-between gap-2.5 sm:flex-row sm:items-center">
                <v-checkbox
                    v-if="!task.officer_signed"
                    v-model="selected"
                    :value="task.id"
                    label="Sertakan dokumen ini saat tanda tangan otomatis"
                    color="primary"
                    density="compact"
                    hide-details
                    class="flex-none text-xs sm:text-sm"
                />
                <div v-else class="flex items-center gap-1.5 text-xs font-medium text-emerald-700 sm:text-sm">
                    <i class="fas fa-check-circle"></i><span>Sudah ditandatangani pada {{ task.officer_signed_at_formatted }}</span>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <v-btn @click="emit('close')" size="small" color="neutral" variant="outlined">Tutup</v-btn>
                    <v-btn v-if="!task.officer_signed" :disabled="!task.officer_has_signature || signing" @click="emit('sign', task.id)" size="small" color="primary" variant="flat">
                        <i class="fas" :class="signing ? 'fa-spinner fa-spin' : 'fa-signature'"></i><span>Tandatangani Dokumen Ini</span>
                    </v-btn>
                </div>
            </div>
        </template>
    </BaseModal>
</template>
