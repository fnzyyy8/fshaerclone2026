<script setup lang="ts">
import { mdiDelete, mdiDotsVertical, mdiEye, mdiPencil } from '@mdi/js';
import type { ModuleRecord } from '@/domains/modules/types/record';

// "⋮" menu of a module row (SK / SR / Gas In), same look as CustomerRowMenu: Vuetify
// VMenu rendered in <body>, so the table does not clip it. Detail and Edit are still
// Blade pages (plain links); Edit and Hapus only show when allowed.
// disabled: the list is loading (usePageLoading), so the menu cannot open.

defineProps<{ record: ModuleRecord; disabled?: boolean }>();

const emit = defineEmits<{ delete: [] }>();
</script>

<template>
    <v-menu location="bottom end" scroll-strategy="close" :disabled="disabled">
        <template #activator="{ props: activator }">
            <v-btn
                v-bind="activator"
                :icon="mdiDotsVertical"
                variant="text"
                size="small"
                density="comfortable"
                aria-label="Menu Aksi"
                class="text-gray-500"
                :disabled="disabled"
            />
        </template>

        <!-- Each item sets one base-color, so its icon and text share it. -->
        <v-list density="compact" min-width="160" class="row-menu">
            <v-list-item :href="record.show_url" title="Detail" :prepend-icon="mdiEye" base-color="neutral" />
            <v-list-item v-if="record.edit_url" :href="record.edit_url" title="Edit" :prepend-icon="mdiPencil" base-color="warning" />
            <v-list-item v-if="record.delete_url" title="Hapus" :prepend-icon="mdiDelete" base-color="error" @click="emit('delete')" />
        </v-list>
    </v-menu>
</template>

<style scoped>
/* Vuetify dims list icons (medium emphasis); keep them as strong as the text. */
.row-menu :deep(.v-list-item__prepend > .v-icon) {
    opacity: 1;
}
</style>
