<script setup lang="ts">
import type { SummaryColor, SummaryItem } from '@/domains/imports/types/import';

// Row of result counters (Berhasil / Diskip / Gagal ...) shown after an import.

defineProps<{ items: SummaryItem[] }>();

const styles: Record<SummaryColor, string> = {
    green: 'border-green-200 bg-green-50 text-green-700',
    blue: 'border-blue-200 bg-blue-50 text-blue-700',
    yellow: 'border-yellow-200 bg-yellow-50 text-yellow-700',
    red: 'border-red-200 bg-red-50 text-red-700',
};
</script>

<template>
    <div class="grid grid-cols-2 gap-3" :class="items.length > 3 ? 'md:grid-cols-4' : 'md:grid-cols-3'">
        <div v-for="item in items" :key="item.label" class="rounded-lg border p-4" :class="styles[item.color]">
            <div class="text-sm font-medium opacity-80">{{ item.label }}</div>
            <div class="text-2xl font-bold">{{ item.value }}</div>
        </div>
    </div>
</template>
