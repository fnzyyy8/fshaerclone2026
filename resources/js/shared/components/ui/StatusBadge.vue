<script setup lang="ts">
import { computed } from 'vue';
import { statusStyle } from '@/shared/utils/status';

// Coloured status pill, e.g. <StatusBadge :status="row.module_status" />.
// Labels and colours come from utils/status.ts.

const props = withDefaults(
    defineProps<{
        status: string | null | undefined;
        /** Overrides the label from utils/status.ts. */
        label?: string;
        size?: 'sm' | 'md';
    }>(),
    { label: undefined, size: 'sm' },
);

const style = computed(() => statusStyle(props.status));
</script>

<template>
    <span
        class="inline-flex items-center rounded-full font-semibold whitespace-nowrap"
        :class="[style.badgeClass, size === 'sm' ? 'px-2 py-1 text-xs' : 'px-3 py-1.5 text-sm']"
    >
        {{ label ?? style.label }}
    </span>
</template>
