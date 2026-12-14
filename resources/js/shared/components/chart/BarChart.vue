<script setup lang="ts">
import { computed } from 'vue';
import BaseChart from './BaseChart.vue';
import { baseOption, cartesianAxes, CHART_INK, seriesColor, type ChartSeries, type ECOption } from './echarts';

// Bar chart, grouped or stacked, vertical or horizontal:
//   <BarChart :labels="['Jan', 'Feb']" :series="[{ name: 'SK', data: [12, 30] }]" />
//   <BarChart :labels="modules" :series="statusSeries" stacked horizontal height="240px" />
const props = withDefaults(
    defineProps<{
        labels: string[];
        series: ChartSeries[];
        stacked?: boolean;
        horizontal?: boolean;
        /** Print each value on its bar (use when there are few bars). */
        showValues?: boolean;
        height?: string;
        loading?: boolean;
    }>(),
    { stacked: false, horizontal: false, showValues: false, height: '300px', loading: false },
);

const option = computed<ECOption>(() => {
    // Rounded corners only on the outer end of the bar; a stack rounds its last segment only.
    const end = props.horizontal ? [0, 4, 4, 0] : [4, 4, 0, 0];
    const last = props.series.length - 1;

    return {
        ...baseOption(props.series.length),
        ...cartesianAxes(props.labels, props.horizontal),
        tooltip: { ...baseOption(0).tooltip, trigger: 'axis', axisPointer: { type: 'shadow' } },
        series: props.series.map((s, i) => ({
            type: 'bar' as const,
            name: s.name,
            data: s.data,
            stack: props.stacked ? 'total' : undefined,
            barMaxWidth: 32,
            itemStyle: {
                color: seriesColor(s.color, i),
                borderRadius: !props.stacked || i === last ? end : 0,
                // 2px surface gap between neighbouring bars and stacked segments.
                borderColor: CHART_INK.surface,
                borderWidth: props.stacked ? 1 : 0,
            },
            label: {
                show: props.showValues,
                position: props.stacked ? ('inside' as const) : props.horizontal ? ('right' as const) : ('top' as const),
                color: props.stacked ? CHART_INK.surface : CHART_INK.text,
                fontSize: 11,
            },
        })),
    };
});
</script>

<template>
    <BaseChart :option="option" :height="height" :loading="loading" />
</template>
