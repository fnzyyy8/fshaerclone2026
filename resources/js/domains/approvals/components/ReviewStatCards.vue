<script setup lang="ts">
import { mdiAccountClockOutline, mdiCheckCircle, mdiCloseCircle, mdiImageMultipleOutline } from '@mdi/js';
import type { ReviewStats } from '@/domains/approvals/types/review';
import StatCard from '@/shared/components/ui/StatCard.vue';

// Review dashboard numbers; the SK / SR / Gas In split of each sits under the cards.

defineProps<{ stats: ReviewStats }>();

function split(counts: { sk: number; sr: number; gas_in: number }): string {
    return `SK ${counts.sk} · SR ${counts.sr} · GI ${counts.gas_in}`;
}
</script>

<template>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div>
            <StatCard label="Pelanggan siap review" :value="stats.customers_ready.total" :icon="mdiAccountClockOutline" color="blue" />
            <div class="mt-1 px-1 text-xs text-gray-500">{{ split(stats.customers_ready) }}</div>
        </div>
        <div>
            <StatCard label="Foto siap review" :value="stats.photos_ready.total" :icon="mdiImageMultipleOutline" color="orange" />
            <div class="mt-1 px-1 text-xs text-gray-500">{{ split(stats.photos_ready) }}</div>
        </div>
        <div>
            <StatCard label="Disetujui" :value="stats.approved.total" :icon="mdiCheckCircle" color="green" />
            <div class="mt-1 px-1 text-xs text-gray-500">+{{ stats.approved.today }} hari ini</div>
        </div>
        <div>
            <StatCard label="Ditolak" :value="stats.rejected.total" :icon="mdiCloseCircle" color="red" />
            <div class="mt-1 px-1 text-xs text-gray-500">+{{ stats.rejected.today }} hari ini</div>
        </div>
    </div>
</template>
