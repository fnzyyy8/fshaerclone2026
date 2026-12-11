<script setup lang="ts">
import type { SummaryColor } from '@/domains/imports/types/import';

// Collapsible block of import details (v-expansion-panel), title in the block's colour.
// The table or list goes in the default slot.

withDefaults(defineProps<{ title: string; count: number; icon: string; color: SummaryColor | 'orange'; open?: boolean }>(), { open: false });

// Title colour of each block (Tailwind 700 shades).
const colors = { green: '#15803d', blue: '#1d4ed8', yellow: '#a16207', red: '#b91c1c', orange: '#c2410c' } as const;
</script>

<template>
    <v-expansion-panels :model-value="open ? 0 : undefined" variant="accordion" rounded="lg">
        <v-expansion-panel :value="0" elevation="0" class="border border-gray-200">
            <v-expansion-panel-title class="text-sm font-semibold">
                <span :style="{ color: colors[color] }"><i class="fas mr-2" :class="`fa-${icon}`"></i>{{ title }} ({{ count }})</span>
            </v-expansion-panel-title>
            <v-expansion-panel-text>
                <div class="max-h-96 overflow-auto rounded-sm border border-gray-200 text-xs">
                    <slot />
                </div>
            </v-expansion-panel-text>
        </v-expansion-panel>
    </v-expansion-panels>
</template>
