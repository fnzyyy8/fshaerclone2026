<script setup lang="ts">
import { mdiMapMarkerMultiple } from '@mdi/js';
import { computed, ref } from 'vue';
import { dashboardApi } from '@/domains/dashboard/services/dashboardApi';
import type { DashboardData, MapCustomer, MarkerDetail } from '@/domains/dashboard/types/dashboard';
import { PROGRESS_STEPS as STEPS } from '@/domains/dashboard/utils/colors';
import StreetMap, { type StreetMapLegendGroup, type StreetMapPoint } from '@/shared/components/map/StreetMap.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import LoadingSpinner from '@/shared/components/ui/LoadingSpinner.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';
import { useToast } from '@/shared/composables/useToast';
import { formatCoordinate } from '@/shared/utils/format';

// Customers with coordinates on a street map. Each customer sits in the layer of the step
// it is at; the legend below the map groups them by module (SK, SR, Gas In) and by status
// (Validasi, Selesai, Batal), with counts, and hides/shows them. Clicking a point opens the
// customer's detail (route dashboard.marker-detail).

const props = defineProps<{
    customers: MapCustomer[];
    stats: DashboardData['maps_stats'] | undefined;
    loading: boolean;
    /** Changes with every reload, so the map zooms to the new points. */
    fitKey?: string;
}>();

const hiddenModules = ref<string[]>([]);

const layersOf = (keys: string[]) =>
    STEPS.filter((step) => keys.includes(step.key)).map((step) => ({ key: step.key, label: step.label, color: step.color }));

const legend: StreetMapLegendGroup[] = [
    { key: 'modul', label: 'Modul', items: layersOf(['sk', 'sr', 'gas_in']) },
    { key: 'status', label: 'Status Pelanggan', items: layersOf(['validasi', 'done', 'batal']) },
];

/** Batal customers show as batal whatever step they stopped at. */
const stepOf = (customer: MapCustomer) => (customer.status === 'batal' ? 'batal' : (customer.progress ?? 'validasi'));

const points = computed<StreetMapPoint[]>(() =>
    props.customers.map((customer) => ({
        id: customer.reff_id,
        name: customer.title ? `${customer.reff_id} · ${customer.title}` : customer.reff_id,
        lat: customer.lat,
        lng: customer.lng,
        layer: stepOf(customer),
    })),
);

const toast = useToast();
const detailOpen = ref(false);
const detailLoading = ref(false);
const detail = ref<MarkerDetail | null>(null);

async function openDetail(point: StreetMapPoint): Promise<void> {
    detail.value = null;
    detailOpen.value = true;
    detailLoading.value = true;
    const result = await dashboardApi.marker(String(point.id));
    detailLoading.value = false;
    if (!result.success) {
        detailOpen.value = false;
        toast.error(result.message ?? 'Detail pelanggan gagal dimuat.');
        return;
    }
    detail.value = result.data;
}
</script>

<template>
    <SectionCard title="Peta Distribusi Pelanggan" :icon="mdiMapMarkerMultiple" description="Pelanggan yang sudah punya koordinat">
        <template #actions>
            <span v-if="stats" class="text-sm text-gray-600">
                {{ stats.customers_with_coordinates }} berkoordinat · {{ stats.customers_without_coordinates }} belum
                ({{ stats.coordinate_coverage_rate }}%)
            </span>
        </template>

        <div class="relative">
            <StreetMap
                v-model:hidden-layers="hiddenModules"
                :points="points"
                :legend="legend"
                :fit-key="fitKey"
                height="480px"
                @point-click="openDetail"
            />
            <div
                v-if="loading"
                class="absolute inset-0 z-10 flex items-center justify-center rounded-lg bg-white/60 text-sm text-gray-600"
            >
                Memuat peta...
            </div>
        </div>

        <BaseModal v-model:open="detailOpen" title="Detail Pelanggan" size="md">
            <LoadingSpinner v-if="detailLoading" label="Memuat detail..." />
            <dl v-else-if="detail" class="grid grid-cols-3 gap-x-4 gap-y-2 text-sm">
                <dt class="text-gray-500">Reff ID</dt>
                <dd class="col-span-2">
                    <a :href="`/customers/${detail.reff_id}`" class="font-mono font-semibold text-aergas-navy hover:underline">{{
                        detail.reff_id
                    }}</a>
                </dd>
                <dt class="text-gray-500">Nama</dt>
                <dd class="col-span-2">{{ detail.title ?? '-' }}</dd>
                <dt class="text-gray-500">Alamat</dt>
                <dd class="col-span-2">{{ detail.alamat ?? '-' }}</dd>
                <dt class="text-gray-500">Wilayah</dt>
                <dd class="col-span-2">{{ [detail.padukuhan, detail.kelurahan].filter(Boolean).join(', ') || '-' }}</dd>
                <dt class="text-gray-500">Jenis</dt>
                <dd class="col-span-2">{{ detail.jenis_pelanggan ?? '-' }}</dd>
                <dt class="text-gray-500">Registrasi</dt>
                <dd class="col-span-2">{{ detail.tanggal_registrasi ?? '-' }}</dd>
                <dt class="text-gray-500">Status</dt>
                <dd class="col-span-2"><StatusBadge :status="detail.status" /></dd>
                <dt class="text-gray-500">Progres</dt>
                <dd class="col-span-2">
                    {{ STEPS.find((step) => step.key === detail?.progress_status)?.label ?? detail.progress_status ?? '-' }}
                    · {{ detail.progress_percentage }}% modul selesai
                </dd>
                <dt class="text-gray-500">Koordinat</dt>
                <dd class="col-span-2">
                    <span class="font-mono">{{ formatCoordinate(detail.coordinates.lat, detail.coordinates.lng) }}</span>
                    <a
                        :href="`https://www.google.com/maps?q=${detail.coordinates.lat},${detail.coordinates.lng}`"
                        target="_blank"
                        rel="noopener"
                        class="ml-2 text-aergas-navy hover:underline"
                        >Buka di Google Maps</a
                    >
                </dd>
                <template v-if="detail.keterangan">
                    <dt class="text-gray-500">Keterangan</dt>
                    <dd class="col-span-2">{{ detail.keterangan }}</dd>
                </template>
            </dl>
        </BaseModal>
    </SectionCard>
</template>
