<script setup lang="ts">
import type { SummaryColor } from '@/domains/imports/types/import';

// Collapsible block of import details (<details>) with a coloured border.
// The table or list goes in the default slot.

withDefaults(defineProps<{ title: string; count: number; icon: string; color: SummaryColor | 'orange'; open?: boolean }>(), { open: false });

const styles = {
    green: 'border-green-300 text-green-800',
    blue: 'border-blue-300 text-blue-800',
    yellow: 'border-yellow-300 text-yellow-800',
    red: 'border-red-300 text-red-800',
    orange: 'border-orange-300 text-orange-800',
} as const;
</script>

<template>
    <details class="rounded-lg border bg-white p-4" :class="styles[color].split(' ')[0]" :open="open">
        <summary class="flex cursor-pointer items-center gap-2 text-sm font-semibold" :class="styles[color].split(' ')[1]">
            <i class="fas" :class="`fa-${icon}`"></i>{{ title }} ({{ count }})
        </summary>
        <div class="mt-4 max-h-96 overflow-auto rounded-sm border border-gray-200 text-xs">
            <slot />
        </div>
    </details>
</template>
