<script setup lang="ts">
import type { LocationHierarchy } from '@/domains/projects/types/project';

// <datalist> suggestions from location_options, shared by every region row.

defineProps<{ hierarchy: LocationHierarchy }>();

const lists = [
    { id: 'dl-provinsi', level: 'provinsi' },
    { id: 'dl-kota', level: 'kota_kabupaten' },
    { id: 'dl-kecamatan', level: 'kecamatan' },
    { id: 'dl-kelurahan', level: 'kelurahan' },
] as const;
</script>

<template>
    <datalist v-for="list in lists" :id="list.id" :key="list.id">
        <option v-for="option in hierarchy[list.level]" :key="option.id" :value="option.name"></option>
    </datalist>
</template>
