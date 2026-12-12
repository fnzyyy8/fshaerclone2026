<script setup lang="ts">
import { mdiFilePdfBox } from '@mdi/js';
import type { ModuleDocument } from '@/domains/modules/types/record';
import { useBaSignature } from '@/shared/composables/useBaSignature';

// PDF buttons of a record (isometric, Berita Acara). The customer must sign the document
// first: when not signed yet, the signature modal opens and the PDF follows after saving.

const props = defineProps<{ documents: ModuleDocument[]; reffId: string; customerName: string }>();

const { requireSignatureAndRun } = useBaSignature();

function open(doc: ModuleDocument): void {
    void requireSignatureAndRun({ reffId: props.reffId, baType: doc.ba_type, baLabel: doc.ba_label, customerName: props.customerName }, () =>
        window.open(doc.url, '_blank', 'noopener'),
    );
}
</script>

<template>
    <v-btn v-for="doc in documents" :key="doc.ba_type" color="secondary" variant="tonal" :prepend-icon="mdiFilePdfBox" @click="open(doc)">{{ doc.label }}</v-btn>
</template>
