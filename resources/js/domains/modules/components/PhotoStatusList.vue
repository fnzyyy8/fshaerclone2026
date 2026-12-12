<script setup lang="ts">
import { mdiAlert, mdiCheckCircle, mdiCloseCircle } from '@mdi/js';
import type { PhotoSlotStatus, PhotoStatus } from '@/domains/modules/types/record';

// Required photos of a record with their state, e.g. in the "Status Foto" column:
// one tonal Vuetify chip per photo slot. A missing photo shows only the red icon.

defineProps<{ photos: PhotoStatus[] }>();

const look: Record<PhotoSlotStatus, { icon: string; text: string; color: string }> = {
    uploaded: { icon: mdiCheckCircle, text: 'Ada', color: '#16a34a' },
    missing: { icon: mdiCloseCircle, text: '', color: '#dc2626' },
    corrupted: { icon: mdiAlert, text: 'Rusak', color: '#ca8a04' },
};
</script>

<template>
    <div class="flex flex-col items-stretch gap-1">
        <v-chip
            v-for="photo in photos"
            :key="photo.field"
            :color="look[photo.status].color"
            :prepend-icon="look[photo.status].icon"
            variant="tonal"
            size="x-small"
            label
            :title="photo.label"
            class="justify-start!"
        >
            <span class="min-w-0 flex-1 truncate font-medium">{{ photo.label }}</span>
            <span v-if="look[photo.status].text" class="ml-2 shrink-0 opacity-80">{{ look[photo.status].text }}</span>
        </v-chip>
    </div>
</template>
