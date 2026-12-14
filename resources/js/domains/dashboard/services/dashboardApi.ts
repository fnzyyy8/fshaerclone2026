// Calls to the JSON endpoints of DashboardController (routes dashboard.*).
import type {
    DashboardData,
    DashboardFilters,
    InstallationTrend,
    MarkerDetail,
    PipeExceedRow,
    TrendModule,
    TrendPeriod,
} from '@/domains/dashboard/types/dashboard';
import { api } from '@/shared/utils/api';

/** Only the filters that are set, so the server sees no empty parameters. */
function setFilters(filters: DashboardFilters): Partial<DashboardFilters> {
    return Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== ''));
}

export const dashboardApi = {
    data: (filters: DashboardFilters) =>
        api<{ data: DashboardData }>({
            url: '/dashboard/data',
            params: { ...setFilters(filters), include_coordinates: 1 },
        }),

    installationTrend: (period: TrendPeriod, days: number, module: TrendModule) =>
        api<{ data: InstallationTrend }>({ url: '/dashboard/installation-trend', params: { period, days, module } }),

    marker: (reffId: string) => api<{ data: MarkerDetail }>({ url: `/dashboard/marker/${encodeURIComponent(reffId)}` }),

    pipeExceed: () => api<{ data: PipeExceedRow[]; threshold: number }>({ url: '/dashboard/pipe-exceed-detail' }),
};
