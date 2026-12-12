<script setup lang="ts">
import { mdiChevronDown } from '@mdi/js';
import { ref } from 'vue';

// Expandable status chip of a photo ("Approved by Tracer", "Rejected by CGP", ...) with the
// date, the reviewer and the notes; the slot holds extra content such as a revert button.

withDefaults(
    defineProps<{
        text: string;
        color: 'success' | 'error' | 'warning' | 'info';
        at: string | null;
        atLabel: string;
        user: string | null;
        notes: string | null;
        notesLabel?: string;
    }>(),
    { notesLabel: 'Notes' },
);

const expanded = ref(false);
</script>

<template>
    <div>
        <v-btn block size="small" variant="tonal" :color="color" :append-icon="mdiChevronDown" class="justify-between!" @click="expanded = !expanded">
            {{ text }}
        </v-btn>
        <v-expand-transition>
            <v-alert v-show="expanded" :color="color" variant="tonal" density="compact" class="mt-2 text-xs">
                <div class="flex justify-between gap-2">
                    <span class="text-gray-600">{{ atLabel }}:</span><span class="font-medium">{{ at ?? '-' }}</span>
                </div>
                <div v-if="user" class="mt-1"><i class="fas fa-user mr-1"></i>{{ user }}</div>
                <div v-if="notes" class="mt-2 border-t border-current/20 pt-2">
                    <div class="mb-1 font-medium text-gray-600">{{ notesLabel }}:</div>
                    <div class="rounded-sm bg-white p-2">{{ notes }}</div>
                </div>
                <div v-else class="mt-1 text-gray-500 italic">No {{ notesLabel.toLowerCase() }}</div>
                <slot />
            </v-alert>
        </v-expand-transition>
    </div>
</template>
