<script setup lang="ts">
import { mdiCheckDecagram, mdiCloseOctagon, mdiMagnify } from '@mdi/js';
import type { ModuleTimelineEvent } from '@/domains/modules/types/record';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// Approvals of a record and the latest photo rejection of each reviewer (Vuetify VTimeline).

defineProps<{ events: ModuleTimelineEvent[] }>();

const look: Record<ModuleTimelineEvent['type'], { color: string; icon: string }> = {
    tracer_approved: { color: '#9333ea', icon: mdiMagnify },
    cgp_approved: { color: '#16a34a', icon: mdiCheckDecagram },
    tracer_rejected: { color: '#dc2626', icon: mdiCloseOctagon },
    cgp_rejected: { color: '#ea580c', icon: mdiCloseOctagon },
};
</script>

<template>
    <SectionCard v-if="events.length" title="Timeline Approval" icon="clipboard-check">
        <v-timeline side="end" density="compact" align="start" truncate-line="both">
            <v-timeline-item v-for="event in events" :key="event.type" :dot-color="look[event.type].color" :icon="look[event.type].icon" size="small" fill-dot>
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <span class="font-medium text-gray-900">{{ event.title }}</span>
                    <span class="text-xs text-gray-500">{{ event.at }}</span>
                </div>
                <div v-if="event.by" class="text-sm text-gray-600">oleh {{ event.by }}</div>
                <div v-if="event.photo" class="text-xs text-gray-500">Foto: {{ event.photo }}</div>
                <div v-if="event.notes" class="mt-1 text-sm text-gray-700">{{ event.notes }}</div>
            </v-timeline-item>
        </v-timeline>
    </SectionCard>
</template>
