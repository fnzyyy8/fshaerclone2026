<script setup lang="ts">
import type { BroadcastItem } from '@/shared/types/broadcast';

// The broadcast card shared by the user popup and the super admin preview
// (was components/broadcast/panel.blade.php). Footer buttons go in the slot.

defineProps<{ item: Pick<BroadcastItem, 'title' | 'message' | 'image'>; counter?: string }>();
</script>

<template>
    <div class="relative flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div class="flex items-center justify-between gap-3 bg-gray-900 px-5 py-3 text-white">
            <div class="flex min-w-0 items-center gap-2">
                <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-aergas-orange/15 text-aergas-orange">
                    <i class="fas fa-bullhorn text-sm"></i>
                </span>
                <h2 class="truncate font-semibold">{{ item.title || 'Pengumuman' }}</h2>
            </div>
            <span v-if="counter" class="shrink-0 rounded-full bg-white/15 px-2 py-0.5 text-xs text-gray-100">{{ counter }}</span>
        </div>
        <div class="overflow-y-auto">
            <img v-if="item.image" :src="item.image" alt="Gambar pengumuman" class="max-h-[60vh] w-full bg-gray-50 object-contain" />
            <p v-if="item.message" class="px-5 py-4 text-sm break-words whitespace-pre-line text-gray-700">{{ item.message }}</p>
        </div>
        <div class="flex justify-end gap-2 border-t border-gray-100 px-5 py-3">
            <slot />
        </div>
    </div>
</template>
