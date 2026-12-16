<script setup lang="ts">
import {
    mdiAccountGroup,
    mdiAccountMultipleOutline,
    mdiCamera,
    mdiCancel,
    mdiChartDonut,
    mdiCheckCircleOutline,
    mdiClipboardCheckOutline,
    mdiClockOutline,
    mdiPercentOutline,
    mdiProgressClock,
    mdiRefresh,
    mdiShieldCheckOutline,
    mdiTimerAlertOutline,
} from '@mdi/js';
import { Head, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, onMounted, reactive, ref, watch } from 'vue';
import ChartCard from '@/domains/dashboard/components/ChartCard.vue';
import PipeStatsCard from '@/domains/dashboard/components/PipeStatsCard.vue';
import { dashboardApi } from '@/domains/dashboard/services/dashboardApi';
import type { DashboardData, DashboardFilters } from '@/domains/dashboard/types/dashboard';
import { MODULE_COLORS, NEUTRAL_COLOR, PROGRESS_STEPS } from '@/domains/dashboard/utils/colors';
import { SERIES_COLORS, STATUS_COLORS, type ChartSlice } from '@/shared/components/chart/colors';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import FilterSelect, { type FilterOption } from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import StatCard from '@/shared/components/ui/StatCard.vue';
import { useToast } from '@/shared/composables/useToast';

// /dashboard — was resources/views/dashboard.blade.php (+ components/maps-view).
// The page loads its numbers from the JSON endpoints of DashboardController; the
// filters below apply to the customer numbers, the map and the progress charts.

// The charts (ECharts) and the map (Leaflet) load in their own chunks after the page shows,
// so the dashboard's numbers appear first.
const BarChart = defineAsyncComponent(() => import('@/shared/components/chart/BarChart.vue'));
const PieChart = defineAsyncComponent(() => import('@/shared/components/chart/PieChart.vue'));
const CustomerMapCard = defineAsyncComponent(() => import('@/domains/dashboard/components/CustomerMapCard.vue'));
const InstallationTrendCard = defineAsyncComponent(() => import('@/domains/dashboard/components/InstallationTrendCard.vue'));

const props = defineProps<{
    projects: FilterOption[];
    showProjectFilter: boolean;
}>();

setLayoutProps({ title: 'Dashboard' });

const user = computed(() => usePage().props.auth.user);
const hasRole = (...roles: string[]) => roles.some((role) => user.value?.roles.includes(role));
const roleLabel = (role: string) => role.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());

const EMPTY_FILTERS: DashboardFilters = { project_id: '', kecamatan: '', kelurahan: '', padukuhan: '', from: '', to: '' };
const filters = reactive<DashboardFilters>({ ...EMPTY_FILTERS });

const data = ref<DashboardData | null>(null);
const loading = ref(false);
const lastUpdated = ref('');
const toast = useToast();

// Only the newest request may fill the page, so a slow older one cannot overwrite it.
let request = 0;

async function load(): Promise<void> {
    const current = ++request;
    loading.value = true;
    const result = await dashboardApi.data(filters);
    if (current !== request) {
        return;
    }
    loading.value = false;
    if (!result.success) {
        toast.error(result.message ?? 'Data dashboard gagal dimuat.');
        return;
    }
    data.value = result.data;
    lastUpdated.value = new Date().toLocaleTimeString('id-ID');
}

onMounted(load);

// A wider area resets the narrower ones below it.
watch(() => filters.project_id, () => Object.assign(filters, { kecamatan: '', kelurahan: '', padukuhan: '' }));
watch(() => filters.kecamatan, () => Object.assign(filters, { kelurahan: '', padukuhan: '' }));
watch(() => ({ ...filters }), load, { deep: true });

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));

function resetFilters(): void {
    Object.assign(filters, EMPTY_FILTERS);
}

const toOptions = (values: string[] | undefined): FilterOption[] => (values ?? []).map((value) => ({ value, label: value }));
const kecamatanOptions = computed(() => toOptions(data.value?.filter_options.kecamatan));
const kelurahanOptions = computed(() => toOptions(data.value?.filter_options.kelurahan));
const padukuhanOptions = computed(() => toOptions(data.value?.filter_options.padukuhan));

const totals = computed(() => data.value?.totals);
const modules = computed(() => data.value?.modules);

/** Server values in their fixed order, renamed and coloured here. */
function slices(values: number[] | undefined, names: string[], colors: string[]): ChartSlice[] {
    return names.map((name, i) => ({ name, value: values?.[i] ?? 0, color: colors[i] }));
}

const photoApproval = computed(() =>
    slices(
        data.value?.donut_stats.photo_approval.data,
        ['Disetujui CGP', 'Menunggu CGP', 'Menunggu Tracer', 'Ditolak'],
        [STATUS_COLORS.good, STATUS_COLORS.warning, SERIES_COLORS[0], STATUS_COLORS.critical],
    ),
);

const completionStatus = computed(() =>
    slices(
        modules.value?.pie_charts.completion_status.data,
        ['Selesai', 'Dalam Review', 'Draft', 'Ditolak'],
        [STATUS_COLORS.good, STATUS_COLORS.warning, NEUTRAL_COLOR, STATUS_COLORS.critical],
    ),
);

const customerTypes = computed<ChartSlice[]>(() => {
    const set = data.value?.donut_stats.customer_types;
    return (set?.labels ?? []).map((name, i) => ({ name, value: set?.data[i] ?? 0 }));
});

const moduleTotals = computed(() =>
    slices(
        [modules.value?.sk.total ?? 0, modules.value?.sr.total ?? 0, modules.value?.gas_in.total ?? 0],
        ['SK', 'SR', 'Gas In'],
        [MODULE_COLORS.sk, MODULE_COLORS.sr, MODULE_COLORS.gas_in],
    ),
);

const statusLabels = ['Draft', 'Dalam Review', 'Selesai', 'Ditolak'];
const statusByModule = computed(() =>
    (['sk', 'sr', 'gas_in'] as const).map((key) => {
        const counts = modules.value?.[key];
        return {
            name: { sk: 'SK', sr: 'SR', gas_in: 'Gas In' }[key],
            data: [counts?.draft ?? 0, counts?.in_progress ?? 0, counts?.completed ?? 0, counts?.rejected ?? 0],
            color: MODULE_COLORS[key],
        };
    }),
);

const progressSeries = computed(() => [
    { name: 'Pelanggan', data: PROGRESS_STEPS.map((_, i) => modules.value?.pie_charts.progress_distribution.data[i] ?? 0) },
]);

const isEmpty = (values: { value: number }[]) => values.every((slice) => slice.value === 0);
const percent = (value: number | null | undefined) => `${value ?? 0}%`;

</script>

<template>
    <Head title="Dashboard" />

    <div class="space-y-6">
        <PageHeader title="Dashboard JARS">
            <template #subtitle>
                Selamat datang kembali, <span class="font-semibold text-aergas-navy">{{ user?.name }}</span>
            </template>
            <template #badges>
                <v-chip v-for="role in user?.roles ?? []" :key="role" size="small" color="primary" variant="tonal">
                    {{ roleLabel(role) }}
                </v-chip>
            </template>
            <template #actions>
                <span v-if="lastUpdated" class="text-sm text-gray-500">Diperbarui {{ lastUpdated }}</span>
                <v-btn color="primary" variant="flat" :prepend-icon="mdiRefresh" :loading="loading" @click="load">Refresh</v-btn>
            </template>
            <template #mobileActions>
                <v-list-item :prepend-icon="mdiRefresh" title="Refresh" @click="load" />
            </template>
        </PageHeader>

        <v-card variant="flat" rounded="lg" border class="p-4! shadow-xs">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7">
                <FilterSelect
                    v-if="showProjectFilter"
                    v-model="filters.project_id"
                    :options="props.projects"
                    all-label="Semua Proyek"
                    aria-label="Proyek"
                />
                <FilterSelect v-model="filters.kecamatan" :options="kecamatanOptions" all-label="Semua Kecamatan" aria-label="Kecamatan" />
                <FilterSelect v-model="filters.kelurahan" :options="kelurahanOptions" all-label="Semua Kelurahan" aria-label="Kelurahan" />
                <FilterSelect v-model="filters.padukuhan" :options="padukuhanOptions" all-label="Semua Padukuhan" aria-label="Padukuhan" />
                <DatePickerField v-model="filters.from" label="Dari tanggal" clearable :max="filters.to || undefined" />
                <DatePickerField v-model="filters.to" label="Sampai tanggal" clearable :min="filters.from || undefined" />
                <v-btn v-if="hasFilters" variant="tonal" color="neutral" class="self-center" @click="resetFilters">Reset</v-btn>
            </div>
        </v-card>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <StatCard label="Total Pelanggan" :value="totals?.total_customers ?? 0" :icon="mdiAccountGroup" color="blue" />
            <StatCard label="Dalam Proses" :value="totals?.in_progress ?? 0" :icon="mdiProgressClock" color="orange" />
            <StatCard label="Selesai" :value="totals?.done ?? 0" :icon="mdiCheckCircleOutline" color="green" />
            <StatCard label="Batal" :value="totals?.batal ?? 0" :icon="mdiCancel" color="red" />
            <StatCard label="Pending Validasi" :value="totals?.pending_validasi ?? 0" :icon="mdiClockOutline" color="purple" />
            <StatCard label="Tingkat Penyelesaian" :value="percent(totals?.completion_rate)" :icon="mdiPercentOutline" color="gray" />
        </div>

        <CustomerMapCard :customers="data?.customers ?? []" :stats="data?.maps_stats" :loading="loading" :fit-key="data?.updated_at" />

        <InstallationTrendCard />

        <PipeStatsCard :stats="data?.pipe_stats" />

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <ChartCard title="Progres Pelanggan" :icon="mdiAccountMultipleOutline" description="Tahap pelanggan saat ini" :empty="!data">
                <BarChart
                    :labels="PROGRESS_STEPS.map((step) => step.label)"
                    :series="progressSeries"
                    show-values
                    :loading="loading"
                    height="280px"
                />
            </ChartCard>
            <ChartCard title="Status per Modul" :icon="mdiChartDonut" description="SK, SR, dan Gas In" :empty="!data">
                <BarChart :labels="statusLabels" :series="statusByModule" :loading="loading" height="280px" />
            </ChartCard>
        </div>

        <div class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-4">
            <ChartCard title="Approval Foto" :icon="mdiCamera" :empty="isEmpty(photoApproval)">
                <PieChart :data="photoApproval" donut height="280px" />
            </ChartCard>
            <ChartCard title="Status Modul" :icon="mdiClipboardCheckOutline" :empty="isEmpty(completionStatus)">
                <PieChart :data="completionStatus" donut height="280px" />
            </ChartCard>
            <ChartCard title="Jenis Pelanggan" :icon="mdiAccountGroup" :empty="isEmpty(customerTypes)">
                <PieChart :data="customerTypes" donut height="280px" />
            </ChartCard>
            <ChartCard title="Total per Modul" :icon="mdiChartDonut" :empty="isEmpty(moduleTotals)">
                <PieChart :data="moduleTotals" donut height="280px" />
            </ChartCard>
        </div>

        <SectionCard v-if="hasRole('tracer', 'super_admin')" title="Tracer" :icon="mdiShieldCheckOutline">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <StatCard label="Foto menunggu review" :value="data?.photos.pending_tracer ?? 0" :icon="mdiCamera" color="blue" />
                <StatCard
                    label="Penyelesaian bulan ini"
                    :value="percent(data?.performance.monthly_completion_rate)"
                    :icon="mdiPercentOutline"
                    color="green"
                />
                <StatCard
                    label="Lewat SLA (24 jam)"
                    :value="data?.performance.sla_compliance.tracer_violations ?? 0"
                    :icon="mdiTimerAlertOutline"
                    color="orange"
                />
            </div>
        </SectionCard>

        <SectionCard v-if="hasRole('admin', 'super_admin')" title="Admin" :icon="mdiShieldCheckOutline">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="Menunggu CGP" :value="data?.photos.pending_cgp ?? 0" :icon="mdiClockOutline" color="blue" />
                <StatCard label="Foto disetujui" :value="data?.photos.approved ?? 0" :icon="mdiCheckCircleOutline" color="green" />
                <StatCard label="Tingkat approval" :value="percent(data?.photos.approval_rate)" :icon="mdiPercentOutline" color="purple" />
                <StatCard
                    label="Kepatuhan SLA"
                    :value="percent(data?.performance.sla_compliance.compliance_percentage)"
                    :icon="mdiShieldCheckOutline"
                    color="orange"
                />
            </div>
        </SectionCard>
    </div>
</template>
