<script setup lang="ts">
import { computed } from 'vue';
import PdfPagesViewer from '@/shared/components/pdf/PdfPagesViewer.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// Preview of the customer's Berita Acara Gas In, with a download button.

const props = defineProps<{ reffId: string; subtitle: string }>();
const open = defineModel<boolean>('open', { required: true });

const base = computed(() => `/customers/${encodeURIComponent(props.reffId)}/berita-acara`);
</script>

<template>
    <BaseModal v-model:open="open" size="xl" full-height title="Preview Berita Acara Gas In">
        <template #header>
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-gray-200 bg-linear-to-r from-purple-50 to-indigo-50 px-4 py-3 sm:px-5">
                <div class="min-w-0">
                    <h3 class="truncate text-base font-semibold text-gray-800"><i class="fas fa-file-pdf mr-2 text-purple-600"></i>Preview Berita Acara Gas In</h3>
                    <p class="truncate text-xs text-gray-600">{{ subtitle }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <v-btn :href="base" color="#9333ea" variant="flat" size="small">
                        <i class="fas fa-download"></i><span class="ml-1.5 hidden sm:inline">Download PDF</span>
                    </v-btn>
                    <v-btn aria-label="Tutup" icon variant="text" color="neutral" size="small" @click="open = false"><i class="fas fa-times"></i></v-btn>
                </div>
            </div>
        </template>
        <PdfPagesViewer :src="open ? `${base}/preview` : null" />
    </BaseModal>
</template>
