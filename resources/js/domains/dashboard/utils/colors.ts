import { SERIES_COLORS, STATUS_COLORS } from '@/shared/components/chart/echarts';

// One colour per thing on every dashboard chart: SK is the same blue in the trend,
// the module charts and on the map.

export const MODULE_COLORS = {
    sk: SERIES_COLORS[0],
    sr: SERIES_COLORS[1],
    gas_in: SERIES_COLORS[2],
} as const;

/** Customer progress steps in workflow order (calon_pelanggan.progress_status, plus batal). */
export const PROGRESS_STEPS = [
    { key: 'validasi', label: 'Validasi', color: SERIES_COLORS[6] },
    { key: 'sk', label: 'SK', color: MODULE_COLORS.sk },
    { key: 'sr', label: 'SR', color: MODULE_COLORS.sr },
    { key: 'gas_in', label: 'Gas In', color: MODULE_COLORS.gas_in },
    { key: 'done', label: 'Selesai', color: STATUS_COLORS.good },
    { key: 'batal', label: 'Batal', color: STATUS_COLORS.critical },
] as const;

/** Neutral grey for "draft / not started" slices. */
export const NEUTRAL_COLOR = '#9ca3af';
