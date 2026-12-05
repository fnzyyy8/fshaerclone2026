<script setup lang="ts">
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// Progress bar plus the validasi → SK → SR → Gas In → Selesai steps.

const props = defineProps<{ progressStatus: string | null; percentage: number }>();

const steps = [
    { key: 'validasi', icon: 'fa-clipboard-check', name: 'Validasi' },
    { key: 'sk', icon: 'fa-fire', name: 'SK' },
    { key: 'sr', icon: 'fa-route', name: 'SR' },
    { key: 'gas_in', icon: 'fa-gas-pump', name: 'Gas In' },
    { key: 'done', icon: 'fa-check-circle', name: 'Selesai' },
];

function state(index: number): 'done' | 'current' | 'pending' {
    const current = steps.findIndex((step) => step.key === props.progressStatus);
    if (index < current || (index === current && props.progressStatus === 'done')) return 'done';
    return index === current ? 'current' : 'pending';
}

const boxClass = {
    done: 'border-green-200 bg-green-50 text-green-700',
    current: 'border-aergas-orange bg-aergas-orange/10 text-aergas-orange',
    pending: 'border-gray-200 bg-gray-50 text-gray-400',
};
const dotClass = { done: 'bg-green-500 text-white', current: 'bg-aergas-orange text-white', pending: 'bg-gray-300 text-gray-500' };
const stateLabel = { done: 'Done', current: 'Current', pending: 'Pending' };
</script>

<template>
    <SectionCard title="Progress Overview">
        <div class="mb-6">
            <div class="mb-2 flex justify-between text-sm text-gray-600">
                <span>Overall Progress</span><span>{{ percentage }}%</span>
            </div>
            <div class="h-3 w-full rounded-full bg-gray-200">
                <div class="h-3 rounded-full bg-linear-to-r from-aergas-navy to-aergas-orange transition-all duration-500" :style="{ width: `${percentage}%` }"></div>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-5">
            <div v-for="(step, index) in steps" :key="step.key" class="rounded-lg border-2 p-4 text-center" :class="boxClass[state(index)]">
                <div class="mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full" :class="dotClass[state(index)]">
                    <i class="fas" :class="state(index) === 'done' ? 'fa-check' : step.icon"></i>
                </div>
                <div class="text-xs font-medium">{{ step.name }}</div>
                <div class="mt-1 text-xs">{{ stateLabel[state(index)] }}</div>
            </div>
        </div>
    </SectionCard>
</template>
