<script setup lang="ts">
import { mdiChartBar } from '@mdi/js';
import { onMounted, ref, watch } from 'vue';
import { dashboardApi } from '@/domains/dashboard/services/dashboardApi';
import type { TrendModule, TrendPeriod } from '@/domains/dashboard/types/dashboard';
import BarChart from '@/shared/components/chart/BarChart.vue';
import { MODULE_COLORS } from '@/domains/dashboard/utils/colors';
import type { ChartSeries } from '@/shared/components/chart/echarts';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import SegmentedTabs, { type SegmentedTab } from '@/shared/components/ui/SegmentedTabs.vue';

// SK / SR / Gas In installations per day, week or month (route dashboard.installation-trend).
// The bars are stacked, so the height of a stack is the total (the old "Total Trend" line).

const periodTabs: SegmentedTab<TrendPeriod>[] = [
    { key: 'daily', label: 'Harian' },
    { key: 'weekly', label: 'Mingguan' },
    { key: 'monthly', label: 'Bulanan' },
];
const dayOptions = [
    { value: 7, label: '7 hari terakhir' },
    { value: 30, label: '30 hari terakhir' },
    { value: 90, label: '90 hari terakhir' },
    { value: 365, label: '1 tahun terakhir' },
];
const moduleOptions = [
    { value: 'sk', label: 'SK' },
    { value: 'sr', label: 'SR' },
    { value: 'gas_in', label: 'Gas In' },
];

// Server labels → short names; each module keeps its colour whichever is shown.
const MODULES: Record<string, { name: string; color: string }> = {
    'SK Installations': { name: 'SK', color: MODULE_COLORS.sk },
    'SR Installations': { name: 'SR', color: MODULE_COLORS.sr },
    'Gas In Completions': { name: 'Gas In', color: MODULE_COLORS.gas_in },
};

const period = ref<TrendPeriod>('daily');
const days = ref<number | string>(30);
const module = ref<string | number>('');

const labels = ref<string[]>([]);
const series = ref<ChartSeries[]>([]);
const loading = ref(false);
const error = ref('');

async function load(): Promise<void> {
    loading.value = true;
    const result = await dashboardApi.installationTrend(period.value, Number(days.value) || 30, (module.value || 'all') as TrendModule);
    loading.value = false;
    if (!result.success) {
        error.value = result.message ?? 'Tren instalasi gagal dimuat.';
        return;
    }
    error.value = '';
    labels.value = result.data.labels;
    series.value = result.data.datasets
        .filter((dataset) => dataset.type === 'bar' && MODULES[dataset.label])
        .map((dataset) => {
            const known = MODULES[dataset.label];
            return { name: known.name, data: dataset.data, color: known.color };
        });
}

onMounted(load);
watch([period, days, module], load);
</script>

<template>
    <SectionCard title="Tren Instalasi" :icon="mdiChartBar" description="Jumlah instalasi SK, SR, dan Gas In">
        <template #actions>
            <SegmentedTabs v-model="period" :tabs="periodTabs" />
        </template>

        <div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:w-1/2">
            <FilterSelect v-model="days" :options="dayOptions" all-label="30 hari terakhir" aria-label="Rentang waktu" />
            <FilterSelect v-model="module" :options="moduleOptions" all-label="Semua modul" aria-label="Modul" />
        </div>

        <p v-if="error" class="py-12 text-center text-sm text-red-600">{{ error }}</p>
        <BarChart v-else :labels="labels" :series="series" stacked :loading="loading" height="320px" />
    </SectionCard>
</template>
