<script setup lang="ts">
import { computed } from 'vue';
import BaseChart from './BaseChart.vue';
import { baseOption, cartesianAxes, CHART_INK, seriesColor, type ChartSeries, type ECOption } from './echarts';

// Line chart for change over time, with a crosshair tooltip:
//   <LineChart :labels="months" :series="[{ name: 'Pelanggan baru', data: counts }]" area />
const props = withDefaults(
    defineProps<{
        labels: string[];
        series: ChartSeries[];
        /** Light fill under each line (best with a single series). */
        area?: boolean;
        smooth?: boolean;
        height?: string;
        loading?: boolean;
    }>(),
    { area: false, smooth: false, height: '300px', loading: false },
);

const option = computed<ECOption>(() => ({
    ...baseOption(props.series.length),
    ...cartesianAxes(props.labels),
    tooltip: {
        ...baseOption(0).tooltip,
        trigger: 'axis',
        axisPointer: { type: 'line', lineStyle: { color: CHART_INK.axis } },
    },
    series: props.series.map((s, i) => {
        const color = seriesColor(s.color, i);

        return {
            type: 'line' as const,
            name: s.name,
            data: s.data,
            smooth: props.smooth,
            lineStyle: { width: 2, color },
            itemStyle: { color, borderColor: CHART_INK.surface, borderWidth: 2 },
            // Points appear only on hover, so a long series stays a clean line.
            symbol: 'circle',
            symbolSize: 8,
            showSymbol: false,
            areaStyle: props.area ? { color, opacity: 0.12 } : undefined,
        };
    }),
}));
</script>

<template>
    <BaseChart :option="option" :height="height" :loading="loading" />
</template>
