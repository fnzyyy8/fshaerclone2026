<script setup lang="ts">
import { computed } from 'vue';
import { statusColor, statusStyle } from '@/shared/utils/status';

// Coloured status chip (Vuetify VChip, tonal), e.g. <StatusBadge :status="row.module_status" />.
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
const color = computed(() => statusColor(props.status));
</script>

<template>
    <v-chip :color="color" variant="tonal" :size="size === 'sm' ? 'small' : 'default'" label class="font-semibold whitespace-nowrap">
        {{ label ?? style.label }}
    </v-chip>
</template>
