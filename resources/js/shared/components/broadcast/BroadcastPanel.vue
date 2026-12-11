<script setup lang="ts">
import { mdiBullhorn } from '@mdi/js';
import type { BroadcastItem } from '@/shared/types/broadcast';

// The broadcast card shared by the user popup and the super admin preview
// (was components/broadcast/panel.blade.php). Footer buttons go in the slot.

defineProps<{ item: Pick<BroadcastItem, 'title' | 'message' | 'image'>; counter?: string }>();
</script>

<template>
    <v-card rounded="xl" class="flex! max-h-[90vh] flex-col">
        <div class="flex items-center justify-between gap-3 bg-gray-900 px-5 py-3 text-white">
            <div class="flex min-w-0 items-center gap-2">
                <v-avatar size="32" color="secondary" variant="tonal">
                    <v-icon :icon="mdiBullhorn" size="16" />
                </v-avatar>
                <h2 class="truncate font-semibold">{{ item.title || 'Pengumuman' }}</h2>
            </div>
            <v-chip v-if="counter" size="small" variant="tonal" class="text-gray-100">{{ counter }}</v-chip>
        </div>
        <div class="overflow-y-auto">
            <img v-if="item.image" :src="item.image" alt="Gambar pengumuman" class="max-h-[60vh] w-full bg-gray-50 object-contain" />
            <p v-if="item.message" class="px-5 py-4 text-sm break-words whitespace-pre-line text-gray-700">{{ item.message }}</p>
        </div>
        <v-divider class="border-gray-100" opacity="1" />
        <v-card-actions class="px-5! py-3!">
            <slot />
        </v-card-actions>
    </v-card>
</template>
