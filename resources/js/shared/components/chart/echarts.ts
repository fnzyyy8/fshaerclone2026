// ECharts setup shared by every chart component (BarChart, LineChart, PieChart).
// Only the pieces used here are imported, so the bundle stays small
// (https://echarts.apache.org/handbook/en/basics/import). Add a chart or component
// to `use([...])` and to ECOption before using it.
import { use, type ComposeOption } from 'echarts/core';
import { BarChart, LineChart, PieChart } from 'echarts/charts';
import type { BarSeriesOption, LineSeriesOption, PieSeriesOption } from 'echarts/charts';
import { AriaComponent, GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import type {
    AriaComponentOption,
    GridComponentOption,
    LegendComponentOption,
    TooltipComponentOption,
} from 'echarts/components';
import { SVGRenderer } from 'echarts/renderers';

use([SVGRenderer, BarChart, LineChart, PieChart, GridComponent, TooltipComponent, LegendComponent, AriaComponent]);

export type ECOption = ComposeOption<
    | BarSeriesOption
    | LineSeriesOption
    | PieSeriesOption
    | GridComponentOption
    | TooltipComponentOption
    | LegendComponentOption
    | AriaComponentOption
>;

/** One named series of numbers, one value per label (bar and line charts). */
export interface ChartSeries {
    name: string;
    data: number[];
    /** Fixed colour for this series, e.g. a STATUS_COLORS value; otherwise the next SERIES_COLORS slot. */
    color?: string;
}

/** One slice of a pie or donut. */
export interface ChartSlice {
    name: string;
    value: number;
    color?: string;
}

// Categorical colours in a fixed order, checked for colour-blind separation.
// Assign them in this order and never reuse one for a different thing on the same chart.
export const SERIES_COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];

// Reserved for states (approved / pending / rejected ...), never for an ordinary series.
// Always pair them with a text label (legend or slice label), never colour alone.
export const STATUS_COLORS = {
    good: '#0aac23',
    warning: '#fbb315',
    serious: '#f18a59',
    critical: '#dc3c3d',
} as const;

export const CHART_INK = {
    text: '#191919',
    muted: '#666666',
    grid: '#e7e7e7',
    axis: '#c2c2c2',
    surface: '#ffffff',
} as const;

/** Colour for the series at `index`, honouring an explicit `color`. */
export function seriesColor(color: string | undefined, index: number): string {
    return color ?? SERIES_COLORS[index % SERIES_COLORS.length];
}

/** Options every chart starts from: font, tooltip look, legend (only with 2+ series), screen-reader description. */
export function baseOption(seriesCount: number): ECOption {
    return {
        textStyle: { fontFamily: 'inherit', color: CHART_INK.text },
        aria: { enabled: true },
        tooltip: {
            confine: true,
            backgroundColor: CHART_INK.surface,
            borderColor: CHART_INK.grid,
            textStyle: { color: CHART_INK.text, fontSize: 12 },
        },
        legend: {
            show: seriesCount > 1,
            bottom: 0,
            icon: 'roundRect',
            itemWidth: 12,
            itemHeight: 12,
            textStyle: { color: CHART_INK.muted, fontSize: 12 },
        },
    };
}

/** Recessive category + value axes for bar and line charts. */
export function cartesianAxes(labels: string[], horizontal = false): Pick<ECOption, 'grid' | 'xAxis' | 'yAxis'> {
    const category = {
        type: 'category' as const,
        data: labels,
        axisLine: { lineStyle: { color: CHART_INK.axis } },
        axisTick: { show: false },
        axisLabel: { color: CHART_INK.muted, fontSize: 12 },
    };
    const value = {
        type: 'value' as const,
        splitLine: { lineStyle: { color: CHART_INK.grid } },
        axisLabel: { color: CHART_INK.muted, fontSize: 12 },
    };

    return {
        grid: { left: 8, right: 16, top: 16, bottom: 40, containLabel: true },
        xAxis: horizontal ? value : category,
        yAxis: horizontal ? category : value,
    };
}
