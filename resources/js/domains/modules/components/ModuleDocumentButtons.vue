<script setup lang="ts">
import { mdiFilePdfBox } from '@mdi/js';
import { ref } from 'vue';
import type { ModuleDocument } from '@/domains/modules/types/record';
import PdfPreviewModal from '@/shared/components/pdf/PdfPreviewModal.vue';
import { useBaSignature } from '@/shared/composables/useBaSignature';

// PDF buttons of a record (isometric, Berita Acara). The customer must sign the document
// first: when not signed yet, the signature modal opens and the PDF follows after saving.
// The PDF opens in the document viewer, which also shows why it cannot be made (e.g. no
// BA template uploaded for the project yet).

const props = defineProps<{ documents: ModuleDocument[]; reffId: string; customerName: string }>();

const { requireSignatureAndRun } = useBaSignature();
const viewing = ref<ModuleDocument | null>(null);
const viewerOpen = ref(false);

function open(doc: ModuleDocument): void {
    void requireSignatureAndRun({ reffId: props.reffId, baType: doc.ba_type, baLabel: doc.ba_label, customerName: props.customerName }, () => {
        viewing.value = doc;
        viewerOpen.value = true;
    });
}

function withDownload(url: string): string {
    return `${url}${url.includes('?') ? '&' : '?'}download=1`;
}
</script>

<template>
    <v-btn v-for="doc in documents" :key="doc.ba_type" color="secondary" variant="tonal" :prepend-icon="mdiFilePdfBox" @click="open(doc)">{{ doc.label }}</v-btn>
    <PdfPreviewModal
        v-model:open="viewerOpen"
        :title="viewing?.ba_label ?? ''"
        :subtitle="`Reff ID: ${reffId}${customerName ? ` • ${customerName}` : ''}`"
        :src="viewing?.url ?? null"
        :download-url="viewing ? withDownload(viewing.url) : undefined"
    />
</template>
