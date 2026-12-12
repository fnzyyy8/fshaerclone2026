<script setup lang="ts">
import { mdiCheckCircle, mdiCloseCircle, mdiFileDocumentEditOutline, mdiFileDocumentMultipleOutline, mdiMagnify } from '@mdi/js';
import type { ModuleStats } from '@/domains/modules/types/record';
import StatCard from '@/shared/components/ui/StatCard.vue';

// Status counts of an input module (all records the user can see, not only the filtered page).

defineProps<{ stats: ModuleStats }>();
</script>

<template>
    <div class="grid grid-cols-2 gap-4 md:grid-cols-5">
        <StatCard label="Total" :value="stats.total" :icon="mdiFileDocumentMultipleOutline" color="blue" />
        <StatCard label="Draft" :value="stats.draft" :icon="mdiFileDocumentEditOutline" color="orange" />
        <StatCard label="Siap Review" :value="stats.ready" :icon="mdiMagnify" color="purple" />
        <StatCard label="Completed" :value="stats.completed" :icon="mdiCheckCircle" color="green" />
        <StatCard label="Rejected" :value="stats.rejected" :icon="mdiCloseCircle" color="red" />
    </div>
</template>
