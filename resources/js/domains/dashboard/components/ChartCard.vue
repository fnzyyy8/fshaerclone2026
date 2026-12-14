<script setup lang="ts">
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// SectionCard for one chart: shows "Belum ada data" instead of an empty chart.
defineProps<{ title: string; icon: string; description?: string; empty: boolean }>();
</script>

<template>
    <SectionCard :title="title" :icon="icon" :description="description">
        <p v-if="empty" class="flex h-[260px] items-center justify-center text-sm text-gray-500">Belum ada data</p>
        <slot v-else />
    </SectionCard>
</template>
