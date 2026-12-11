<script setup lang="ts">
// Coloured number tile (icon, label, value) as a Vuetify VCard (tonal), e.g.
//   import { mdiBell } from '@mdi/js';
//   <StatCard label="Total" :value="stats.total" :icon="mdiBell" color="blue" />

withDefaults(
    defineProps<{
        label: string;
        value: number | string;
        /** MDI SVG path from @mdi/js, e.g. mdiBell. */
        icon: string;
        color?: 'blue' | 'orange' | 'green' | 'purple' | 'red' | 'gray';
    }>(),
    { color: 'blue' },
);

// Tailwind 600 shades: the card tints its background and text from this colour.
const hex = {
    blue: '#2563eb',
    orange: '#ea580c',
    green: '#16a34a',
    purple: '#9333ea',
    red: '#dc2626',
    gray: '#4b5563',
} as const;
</script>

<template>
    <v-card variant="tonal" :color="hex[color]" rounded="lg">
        <v-card-item>
            <template #prepend>
                <v-avatar :color="hex[color]" rounded="lg" size="40">
                    <v-icon :icon="icon" color="white" size="22" />
                </v-avatar>
            </template>
            <v-card-subtitle class="font-medium opacity-100">{{ label }}</v-card-subtitle>
            <v-card-title class="text-2xl font-bold">{{ value }}</v-card-title>
        </v-card-item>
    </v-card>
</template>
