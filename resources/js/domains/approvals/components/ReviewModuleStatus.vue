<script setup lang="ts">
import type { ReviewModule, ReviewState } from '@/domains/approvals/types/review';

// Review state of one module (SK, SR or Gas In) of a customer, with the CGP rejections
// of its latest photos when there are any.

defineProps<{ module: ReviewModule }>();

const tone: Record<ReviewState, string> = {
    none: 'bg-gray-100 text-gray-500',
    ready: 'bg-yellow-100 text-yellow-800',
    in_progress: 'bg-blue-100 text-blue-800',
    waiting: 'bg-orange-100 text-orange-800',
    approved: 'bg-green-100 text-green-800',
    rejected: 'bg-red-100 text-red-800',
};
</script>

<template>
    <div class="min-w-0">
        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap" :class="tone[module.state]">
            <span class="font-semibold">{{ module.label }}</span>
            <span>· {{ module.text }}</span>
            <span v-if="module.rejected_count && !module.rejections.length">({{ module.rejected_count }} ditolak)</span>
        </span>
        <ul v-if="module.rejections.length" class="mt-1 space-y-1">
            <li v-for="(rejection, i) in module.rejections" :key="i" class="rounded border border-red-200 bg-red-50 px-2 py-1 text-xs">
                <div class="flex items-start justify-between gap-2">
                    <span class="font-medium text-red-800">{{ rejection.label }}</span>
                    <span class="shrink-0 text-[10px] text-red-500">{{ rejection.user_name }}<template v-if="rejection.rejected_at"> · {{ rejection.rejected_at }}</template></span>
                </div>
                <div v-if="rejection.notes" class="text-red-600">{{ rejection.notes }}</div>
            </li>
        </ul>
    </div>
</template>
