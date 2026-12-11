<script setup lang="ts">
import { computed } from 'vue';
import type { SystemStats } from '@/domains/admin/types/settings';

// System Overview, Storage Statistics and Performance Metrics cards.

const props = defineProps<{ stats: SystemStats }>();

// Full class names (not built from a colour) so Tailwind can find them.
const overview = computed(() => {
    const s = props.stats;
    return [
        { label: 'Total Users', sub: `${s.users?.active ?? 0} active / ${s.users?.total ?? 0} total`, value: s.users?.total ?? 0, icon: 'fa-users', box: 'bg-blue-50', dot: 'bg-blue-500', text: 'text-blue-600' },
        { label: 'Customers', sub: 'Registered customers', value: s.customers?.total ?? 0, icon: 'fa-user-check', box: 'bg-green-50', dot: 'bg-green-500', text: 'text-green-600' },
        { label: 'Photo Approvals', sub: `${s.photos?.approval_rate ?? 0}% approval rate`, value: s.photos?.total ?? 0, icon: 'fa-camera', box: 'bg-purple-50', dot: 'bg-purple-500', text: 'text-purple-600' },
        { label: 'SK Module', sub: `${s.modules?.sk?.completed ?? 0} completed`, value: s.modules?.sk?.total ?? 0, icon: 'fa-tasks', box: 'bg-orange-50', dot: 'bg-orange-500', text: 'text-orange-600' },
        { label: 'SR Module', sub: `${s.modules?.sr?.completed ?? 0} completed`, value: s.modules?.sr?.total ?? 0, icon: 'fa-route', box: 'bg-yellow-50', dot: 'bg-yellow-500', text: 'text-yellow-600' },
        { label: 'Gas In Module', sub: `${s.modules?.gas_in?.completed ?? 0} completed`, value: s.modules?.gas_in?.total ?? 0, icon: 'fa-gas-pump', box: 'bg-red-50', dot: 'bg-red-500', text: 'text-red-600' },
    ];
});

const storage = computed(() => [
    { label: 'Total Files', value: props.stats.storage?.total_files ?? 0 },
    { label: 'Total Size', value: props.stats.storage?.total_size_human ?? '0 B' },
    { label: 'Recent Uploads', value: props.stats.storage?.recent_uploads ?? 0 },
]);

const performance = computed(() => [
    { label: 'Daily Completions', value: props.stats.performance?.daily_completions ?? 0, text: 'text-green-600' },
    { label: 'Avg Processing Time', value: `${(props.stats.performance?.avg_processing_time ?? 0).toFixed(1)}h`, text: 'text-blue-600' },
    { label: 'SLA Compliance', value: `${props.stats.performance?.sla_compliance?.compliance_rate ?? 0}%`, text: 'text-purple-600' },
]);
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="p-6! shadow-xs">
        <h2 class="mb-6 text-xl font-semibold text-gray-900">System Overview</h2>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div v-for="item in overview" :key="item.label" class="flex items-center justify-between rounded-lg p-4" :class="item.box">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg" :class="item.dot"><i class="fas text-white" :class="item.icon"></i></div>
                    <div>
                        <div class="font-medium text-gray-900">{{ item.label }}</div>
                        <div class="text-sm text-gray-600">{{ item.sub }}</div>
                    </div>
                </div>
                <div class="text-2xl font-bold" :class="item.text">{{ item.value }}</div>
            </div>
        </div>
    </v-card>

    <v-card variant="flat" rounded="xl" border class="p-6! shadow-xs">
        <h2 class="mb-6 text-xl font-semibold text-gray-900">Storage Statistics</h2>
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
            <div class="space-y-4">
                <div v-for="item in storage" :key="item.label" class="flex items-center justify-between text-sm">
                    <span class="font-medium text-gray-700">{{ item.label }}</span><span class="text-gray-900">{{ item.value }}</span>
                </div>
            </div>
            <div class="space-y-2">
                <div class="mb-3 text-sm font-medium text-gray-700">Storage by Module</div>
                <div v-for="(module, name) in stats.storage?.by_module ?? {}" :key="name" class="flex items-center justify-between text-sm">
                    <span class="text-gray-600">{{ String(name).toUpperCase() }}</span>
                    <div class="text-right">
                        <div class="text-gray-900">{{ module.count }} files</div>
                        <div class="text-xs text-gray-500">{{ module.size_human }}</div>
                    </div>
                </div>
            </div>
        </div>
    </v-card>

    <v-card variant="flat" rounded="xl" border class="p-6! shadow-xs">
        <h2 class="mb-6 text-xl font-semibold text-gray-900">Performance Metrics</h2>
        <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
            <div v-for="item in performance" :key="item.label" class="text-center">
                <div class="text-3xl font-bold" :class="item.text">{{ item.value }}</div>
                <div class="text-sm text-gray-600">{{ item.label }}</div>
            </div>
        </div>
    </v-card>
</template>
