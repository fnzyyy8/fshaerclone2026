<script setup lang="ts">
import { mdiChevronDown, mdiClose, mdiDotsVertical, mdiFileDownload, mdiFileExcel, mdiFileImport, mdiPlus } from '@mdi/js';
import type { CustomerPermissions } from '@/domains/customers/types/customer';

// "Aksi" menu and "Tambah Calon Pelanggan" button of the customers list header.

// disabled: the list is loading (usePageLoading).
const props = defineProps<{ can: CustomerPermissions; selecting: boolean; disabled?: boolean }>();
const emit = defineEmits<{ documents: []; export: [] }>();

const canDownload = props.can.download && props.can.docTypes.length > 0;
const hasMenu = canDownload || props.can.export || props.can.import;
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <v-btn v-if="selecting" variant="tonal" color="neutral" :prepend-icon="mdiClose" @click="emit('documents')">Batal</v-btn>

        <v-menu v-if="hasMenu" location="bottom end" offset="8" :disabled="disabled">
            <template #activator="{ props: activator }">
                <v-btn v-bind="activator" variant="outlined" color="neutral" :prepend-icon="mdiDotsVertical" :append-icon="mdiChevronDown" :disabled="disabled">Aksi</v-btn>
            </template>
            <v-list density="compact" min-width="224" class="action-menu">
                <v-list-item v-if="canDownload && !selecting" title="Download Dokumen" :prepend-icon="mdiFileDownload" base-color="primary" @click="emit('documents')" />
                <v-list-item v-if="can.export" title="Export" :prepend-icon="mdiFileExcel" base-color="success" @click="emit('export')" />
                <v-list-item v-if="can.import" href="/imports/calon-pelanggan" title="Import Excel" :prepend-icon="mdiFileImport" base-color="#9333ea" />
            </v-list>
        </v-menu>

        <v-btn v-if="can.create" href="/customers/create" color="primary" variant="flat" :prepend-icon="mdiPlus">Tambah Calon Pelanggan</v-btn>
    </div>
</template>

<style scoped>
/* Vuetify dims list icons (medium emphasis); keep them as strong as the text. */
.action-menu :deep(.v-list-item__prepend > .v-icon) {
    opacity: 1;
}
</style>
