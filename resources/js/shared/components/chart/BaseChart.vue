<script setup lang="ts">
import VChart from 'vue-echarts';
// Side-effect import: runs the `use([...])` registration even when only the type is needed.
import './echarts';
import type { ECOption } from './echarts';

// Thin wrapper around vue-echarts: fixed height, resizes with its container, and a
// loading overlay. BarChart, LineChart and PieChart build the option and render this.
withDefaults(
    defineProps<{
        option: ECOption;
        /** CSS height of the chart; the width follows the container. */
        height?: string;
        loading?: boolean;
    }>(),
    { height: '300px', loading: false },
);

// A click on a mark (bar, slice, point); see the ECharts "click" event for the fields.
const emit = defineEmits<{ click: [params: { seriesType?: string; dataIndex: number; name: string }] }>();
</script>

<template>
    <div class="w-full" :style="{ height }">
        <VChart
            class="h-full w-full"
            :option="option"
            :loading="loading"
            :loading-options="{ text: 'Memuat data...', color: '#049bd5' }"
            autoresize
            @click="(params) => emit('click', params)"
        />
    </div>
</template>
