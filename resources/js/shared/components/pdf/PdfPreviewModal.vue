<script setup lang="ts">
import { mdiClose, mdiDownload, mdiFilePdfBox, mdiOpenInNew } from '@mdi/js';
import PdfPagesViewer from '@/shared/components/pdf/PdfPagesViewer.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import { pdfTabUrl } from '@/shared/utils/pdf-tab';

// Full-height viewer for one PDF document (a Berita Acara, a template preview, ...):
// every page drawn sharp by PdfPagesViewer, with a header holding the title, an optional
// download button and "open in a new tab". E.g.
//   <PdfPreviewModal v-model:open="open" title="Contoh BA SK" subtitle="SPK Pertama"
//                    :src="previewUrl" :download-url="docxUrl" download-label="Unduh Word" />
// The PDF is only loaded while the modal is open.

withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        /** URL of the PDF to show. */
        src: string | null;
        /** Optional download (the PDF itself, or e.g. the source .docx). */
        downloadUrl?: string;
        downloadLabel?: string;
        /** Show "Buka di tab baru" (opens `src`). */
        openInNewTab?: boolean;
    }>(),
    { subtitle: undefined, downloadUrl: undefined, downloadLabel: 'Unduh PDF', openInNewTab: true },
);

const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <BaseModal v-model:open="open" size="xl" full-height :title="title">
        <template #header>
            <div class="flex shrink-0 items-center gap-3 border-b border-gray-200 bg-linear-to-r from-slate-50 to-blue-50 px-4 py-3 sm:px-5">
                <v-icon :icon="mdiFilePdfBox" color="error" size="28" class="shrink-0" />
                <div class="min-w-0 flex-1">
                    <h3 class="truncate text-base font-semibold text-gray-900">{{ title }}</h3>
                    <p v-if="subtitle" class="truncate text-xs text-gray-600">{{ subtitle }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                    <v-btn
                        v-if="openInNewTab && src"
                        :href="pdfTabUrl(src, title)"
                        target="_blank"
                        rel="noopener"
                        variant="text"
                        size="small"
                        color="neutral"
                        :prepend-icon="$vuetify.display.smAndUp ? mdiOpenInNew : undefined"
                        :icon="$vuetify.display.smAndUp ? undefined : mdiOpenInNew"
                        aria-label="Buka di tab baru"
                    >
                        <span class="hidden sm:inline">Tab baru</span>
                    </v-btn>
                    <v-btn
                        v-if="downloadUrl"
                        :href="downloadUrl"
                        download
                        color="primary"
                        variant="flat"
                        size="small"
                        :prepend-icon="$vuetify.display.smAndUp ? mdiDownload : undefined"
                        :icon="$vuetify.display.smAndUp ? undefined : mdiDownload"
                        :aria-label="downloadLabel"
                    >
                        <span class="hidden sm:inline">{{ downloadLabel }}</span>
                    </v-btn>
                    <v-btn :icon="mdiClose" variant="text" size="small" color="neutral" aria-label="Tutup" @click="open = false" />
                </div>
            </div>
        </template>

        <PdfPagesViewer :src="open ? src : null" />
    </BaseModal>
</template>
