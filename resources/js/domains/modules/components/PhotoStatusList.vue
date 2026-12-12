<script setup lang="ts">
import { mdiAlert, mdiCheckCircle, mdiCloseCircle } from '@mdi/js';
import type { PhotoSlotStatus, PhotoStatus } from '@/domains/modules/types/record';

// Required photos of a record with their state, e.g. in the "Status Foto" column.

defineProps<{ photos: PhotoStatus[] }>();

const look: Record<PhotoSlotStatus, { icon: string; text: string; tone: string }> = {
    uploaded: { icon: mdiCheckCircle, text: 'Ada', tone: 'bg-green-50 text-green-700' },
    missing: { icon: mdiCloseCircle, text: 'Kosong', tone: 'bg-red-50 text-red-700' },
    corrupted: { icon: mdiAlert, text: 'Rusak', tone: 'bg-yellow-50 text-yellow-700' },
};
</script>

<template>
    <ul class="space-y-1">
        <li v-for="photo in photos" :key="photo.field" class="flex items-center gap-1.5 rounded px-2 py-0.5 text-xs" :class="look[photo.status].tone">
            <v-icon :icon="look[photo.status].icon" size="14" />
            <span class="min-w-0 flex-1 truncate font-medium" :title="photo.label">{{ photo.label }}</span>
            <span class="shrink-0 opacity-80">{{ look[photo.status].text }}</span>
        </li>
    </ul>
</template>
