<script setup lang="ts">
import { mdiAlertOutline, mdiCalculator, mdiFileDocumentOutline, mdiRulerSquare } from '@mdi/js';
import { ref } from 'vue';
import { dashboardApi } from '@/domains/dashboard/services/dashboardApi';
import type { DashboardData, PipeExceedRow } from '@/domains/dashboard/types/dashboard';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import LoadingSpinner from '@/shared/components/ui/LoadingSpinner.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import StatCard from '@/shared/components/ui/StatCard.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';

// 1/2" GL Medium pipe length over every SK that filled it in. Pipes longer than the
// threshold (15 m) cost extra; the "Melebihi" tile opens the list of those SK
// (route dashboard.pipe-exceed-detail).

const props = defineProps<{ stats: DashboardData['pipe_stats'] | undefined }>();

const open = ref(false);
const loading = ref(false);
const rows = ref<PipeExceedRow[]>([]);
const error = ref('');

const meters = (value: number | undefined) => `${(value ?? 0).toLocaleString('id-ID', { maximumFractionDigits: 2 })} m`;

async function showExceeding(): Promise<void> {
    if (!props.stats?.exceed_threshold) {
        return;
    }
    open.value = true;
    loading.value = true;
    const result = await dashboardApi.pipeExceed();
    loading.value = false;
    error.value = result.success ? '' : (result.message ?? 'Data gagal dimuat.');
    rows.value = result.success ? result.data : [];
}
</script>

<template>
    <SectionCard title='Panjang Pipa 1/2" GL Medium' :icon="mdiRulerSquare" description="Dari semua SK yang sudah mengisi panjang pipa">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard label="Rata-rata panjang" :value="meters(stats?.average_length)" :icon="mdiRulerSquare" color="blue" />
            <StatCard label="Total panjang pipa" :value="meters(stats?.total_length)" :icon="mdiCalculator" color="purple" />
            <StatCard label="SK dengan data pipa" :value="stats?.total_sk ?? 0" :icon="mdiFileDocumentOutline" color="green" />
            <button
                type="button"
                class="rounded-lg text-left disabled:cursor-default"
                :disabled="!stats?.exceed_threshold"
                :aria-label="`Lihat SK dengan pipa melebihi ${stats?.threshold ?? 15} meter`"
                @click="showExceeding"
            >
                <StatCard
                    :label="`Melebihi ${stats?.threshold ?? 15} m (biaya tambahan)`"
                    :value="stats?.exceed_threshold ?? 0"
                    :icon="mdiAlertOutline"
                    :color="stats?.exceed_threshold ? 'orange' : 'gray'"
                />
            </button>
        </div>

        <BaseModal v-model:open="open" :title="`SK dengan Pipa Melebihi ${stats?.threshold ?? 15} Meter`" size="xl">
            <LoadingSpinner v-if="loading" label="Memuat data..." />
            <p v-else-if="error" class="text-sm text-red-600">{{ error }}</p>
            <EmptyState v-else-if="rows.length === 0" title="Tidak ada SK yang melebihi batas" />
            <v-table v-else density="compact" fixed-header height="60vh">
                <thead>
                    <tr>
                        <th>Reff ID</th>
                        <th>Pelanggan</th>
                        <th>Kelurahan</th>
                        <th class="text-right">Panjang</th>
                        <th class="text-right">Kelebihan</th>
                        <th>Instalasi</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.id">
                        <td>
                            <a :href="`/sk/${row.id}`" class="font-mono font-semibold text-aergas-navy hover:underline">{{ row.reff_id }}</a>
                        </td>
                        <td>
                            <div>{{ row.nama_pelanggan }}</div>
                            <div class="max-w-xs truncate text-xs text-gray-500" :title="row.alamat">{{ row.alamat }}</div>
                        </td>
                        <td>{{ row.kelurahan }}</td>
                        <td class="text-right tabular-nums">{{ meters(row.panjang_pipa) }}</td>
                        <td class="text-right font-semibold text-orange-700 tabular-nums">+{{ meters(row.excess_length) }}</td>
                        <td class="whitespace-nowrap">{{ row.tanggal_instalasi }}</td>
                        <td><StatusBadge :status="row.status" /></td>
                    </tr>
                </tbody>
            </v-table>
        </BaseModal>
    </SectionCard>
</template>
