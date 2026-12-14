<script setup lang="ts">
import { computed } from 'vue';
import PdfPreviewModal from '@/shared/components/pdf/PdfPreviewModal.vue';

// Preview of the customer's Berita Acara Gas In, with a download button.

const props = defineProps<{ reffId: string; subtitle: string }>();
const open = defineModel<boolean>('open', { required: true });

// From the project's BA Gas In template (BaSignatureController::preview).
const base = computed(() => `/signatures/${encodeURIComponent(props.reffId)}/ba_gas_in/preview`);
</script>

<template>
    <PdfPreviewModal
        v-model:open="open"
        title="Preview Berita Acara Gas In"
        :subtitle="subtitle"
        :src="base"
        :download-url="`${base}?download=1`"
        download-label="Download PDF"
    />
</template>
