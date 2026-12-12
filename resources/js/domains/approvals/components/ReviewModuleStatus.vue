<script setup lang="ts">
import type { ReviewModule, ReviewState } from '@/domains/approvals/types/review';

// Review state of one module (SK, SR or Gas In) of a customer as a tonal Vuetify chip,
// with the CGP rejections of its latest photos as small error alerts.

defineProps<{ module: ReviewModule }>();

const color: Record<ReviewState, string> = {
    none: '#4b5563',
    ready: '#ca8a04',
    in_progress: '#2563eb',
    waiting: '#ea580c',
    approved: '#16a34a',
    rejected: '#dc2626',
};
</script>

<template>
    <div class="min-w-0">
        <v-chip :color="color[module.state]" variant="tonal" size="small" label class="whitespace-nowrap">
            <span class="font-semibold">{{ module.label }}</span>
            <span class="ml-1">· {{ module.text }}</span>
            <span v-if="module.rejected_count && !module.rejections.length" class="ml-1">({{ module.rejected_count }} ditolak)</span>
        </v-chip>
        <div v-if="module.rejections.length" class="mt-1 space-y-1">
            <v-alert
                v-for="(rejection, i) in module.rejections"
                :key="i"
                type="error"
                variant="tonal"
                density="compact"
                class="text-xs"
            >
                <div class="flex items-start justify-between gap-2">
                    <span class="font-medium">{{ rejection.label }}</span>
                    <span class="shrink-0 text-[10px] opacity-80">{{ rejection.user_name }}<template v-if="rejection.rejected_at"> · {{ rejection.rejected_at }}</template></span>
                </div>
                <div v-if="rejection.notes">{{ rejection.notes }}</div>
            </v-alert>
        </div>
    </div>
</template>
