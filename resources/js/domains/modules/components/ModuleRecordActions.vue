<script setup lang="ts">
import { mdiDeleteOutline, mdiEyeOutline, mdiPencilOutline } from '@mdi/js';
import type { ModuleRecord } from '@/domains/modules/types/record';

// Detail / Edit / Hapus buttons of a module row. Detail and Edit are still Blade pages,
// so they are plain links (full page load). Edit and Hapus only show when allowed.

defineProps<{ record: ModuleRecord }>();

defineEmits<{ delete: [] }>();
</script>

<template>
    <div class="flex items-center justify-end gap-1">
        <v-btn :href="record.show_url" :icon="mdiEyeOutline" variant="text" size="small" color="neutral" title="Detail" aria-label="Detail" />
        <v-btn
            v-if="record.edit_url"
            :href="record.edit_url"
            :icon="mdiPencilOutline"
            variant="text"
            size="small"
            color="primary"
            title="Edit"
            aria-label="Edit"
        />
        <v-btn
            v-if="record.delete_url"
            :icon="mdiDeleteOutline"
            variant="text"
            size="small"
            color="error"
            title="Hapus"
            aria-label="Hapus"
            @click="$emit('delete')"
        />
    </div>
</template>
