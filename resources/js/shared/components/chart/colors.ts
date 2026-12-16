// Chart colours and data shapes, without ECharts itself: pages can import these and still
// load the chart components (and ECharts) later, in their own chunk.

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
