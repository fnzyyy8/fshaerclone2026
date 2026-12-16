<script setup lang="ts">
import { computed } from 'vue';
import BaseChart from './BaseChart.vue';
import { baseOption, CHART_INK, seriesColor, type ChartSlice, type ECOption } from './echarts';

// Pie or donut for parts of a whole (keep it to a handful of slices):
//   <PieChart :data="[{ name: 'Disetujui', value: 40, color: STATUS_COLORS.good }, ...]" donut />
// Slice labels show the name and share, so the chart reads without relying on colour.
const props = withDefaults(
    defineProps<{
        data: ChartSlice[];
        donut?: boolean;
        /** Hide the labels around the pie (e.g. in a small card); the legend stays. */
        hideLabels?: boolean;
        height?: string;
        loading?: boolean;
    }>(),
    { donut: false, hideLabels: false, height: '300px', loading: false },
);

const option = computed<ECOption>(() => ({
    ...baseOption(props.data.length),
    tooltip: { ...baseOption(0).tooltip, trigger: 'item', formatter: '{b}: {c} ({d}%)' },
    series: [
        {
            type: 'pie' as const,
            radius: props.donut ? ['50%', '72%'] : [0, '72%'],
            center: ['50%', '45%'],
            data: props.data.map((slice, i) => ({
                name: slice.name,
                value: slice.value,
                itemStyle: { color: seriesColor(slice.color, i) },
            })),
            // 2px surface gap between slices.
            itemStyle: { borderColor: CHART_INK.surface, borderWidth: 2 },
            label: { show: !props.hideLabels, formatter: '{b}\n{d}%', color: CHART_INK.text, fontSize: 11 },
            labelLine: { lineStyle: { color: CHART_INK.axis } },
            emphasis: { scaleSize: 4 },
        },
    ],
}));
</script>

<template>
    <BaseChart :option="option" :height="height" :loading="loading" />
</template>
