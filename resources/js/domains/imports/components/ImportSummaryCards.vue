<script setup lang="ts">
import type { SummaryColor, SummaryItem } from '@/domains/imports/types/import';

// Row of result counters (Berhasil / Diskip / Gagal ...) shown after an import.

defineProps<{ items: SummaryItem[] }>();

const colors: Record<SummaryColor, string> = { green: 'success', blue: 'primary', yellow: '#ca8a04', red: 'error' };
</script>

<template>
    <div class="grid grid-cols-2 gap-3" :class="items.length > 3 ? 'md:grid-cols-4' : 'md:grid-cols-3'">
        <v-card v-for="item in items" :key="item.label" variant="tonal" :color="colors[item.color]" rounded="lg" class="p-4!">
            <div class="text-sm font-medium opacity-80">{{ item.label }}</div>
            <div class="text-2xl font-bold">{{ item.value }}</div>
        </v-card>
    </div>
</template>
