<script setup lang="ts">
import { mdiCheck, mdiChevronRight, mdiClockOutline, mdiLock, mdiProgressClock } from '@mdi/js';
import type { ProgressState, ProgressStep } from '@/domains/approvals/types/photo-review';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// SK → SR → Gas In progress of the tracer ("Progress Sequential") or CGP review.

defineProps<{ title: string; steps: ProgressStep[] }>();

const look: Record<ProgressState, { circle: string; text: string; icon: string | null }> = {
    approved: { circle: 'bg-green-100 text-green-600', text: 'text-green-600', icon: mdiCheck },
    ready: { circle: 'bg-yellow-100 text-yellow-600', text: 'text-yellow-600', icon: null },
    available: { circle: 'bg-blue-100 text-blue-600', text: 'text-blue-600', icon: null },
    in_progress: { circle: 'bg-blue-100 text-blue-600', text: 'text-blue-600', icon: mdiProgressClock },
    waiting: { circle: 'bg-orange-100 text-orange-600', text: 'text-orange-600', icon: mdiClockOutline },
    locked: { circle: 'bg-gray-100 text-gray-400', text: 'text-gray-400', icon: mdiLock },
    none: { circle: 'bg-gray-100 text-gray-400', text: 'text-gray-400', icon: mdiClockOutline },
};

function short(step: ProgressStep): string {
    return step.key === 'gas_in' ? 'GI' : step.key.toUpperCase();
}
</script>

<template>
    <SectionCard :title="title">
        <div class="flex items-center justify-between">
            <template v-for="(step, index) in steps" :key="step.key">
                <div class="flex flex-1 flex-col items-center text-center">
                    <div class="mb-2 flex h-12 w-12 items-center justify-center rounded-full font-bold" :class="look[step.state].circle">
                        <v-icon v-if="look[step.state].icon" :icon="look[step.state].icon!" size="24" />
                        <span v-else>{{ short(step) }}</span>
                    </div>
                    <span class="text-sm font-medium" :class="look[step.state].text">{{ step.text }}</span>
                </div>
                <v-icon
                    v-if="index < steps.length - 1"
                    :icon="mdiChevronRight"
                    class="mx-2 shrink-0"
                    :color="step.state === 'approved' ? '#4ade80' : '#d1d5db'"
                />
            </template>
        </div>
    </SectionCard>
</template>
