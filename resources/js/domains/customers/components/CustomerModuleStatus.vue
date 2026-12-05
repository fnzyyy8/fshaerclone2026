<script setup lang="ts">
import type { CustomerModules } from '@/domains/customers/types/customer';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// SK / SR / Gas In of the customer: a link to the record, or a "create" link
// when the user's role may start it.

const props = defineProps<{ reffId: string; modules: CustomerModules; canCreate: Record<'sk' | 'sr' | 'gas_in', boolean> }>();

const rows = [
    { key: 'sk', name: 'SK (Sambungan Kompor)', icon: 'fa-fire', path: 'sk' },
    { key: 'sr', name: 'SR (Sambungan Rumah)', icon: 'fa-route', path: 'sr' },
    { key: 'gas_in', name: 'Gas In', icon: 'fa-gas-pump', path: 'gas-in' },
] as const;

const capitalize = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);
const createUrl = (path: string) => `/${path}/create?reff_id=${encodeURIComponent(props.reffId)}`;
</script>

<template>
    <SectionCard title="Status Modul">
        <div class="space-y-4">
            <div
                v-for="row in rows"
                :key="row.key"
                class="flex items-center justify-between rounded-lg border p-4"
                :class="modules[row.key] ? 'border-green-200 bg-green-50' : 'border-gray-200 bg-gray-50'"
            >
                <div class="flex items-center gap-3">
                    <div class="flex h-8 w-8 items-center justify-center rounded-full" :class="modules[row.key] ? 'bg-green-500' : 'bg-gray-300'">
                        <i class="fas text-sm text-white" :class="row.icon"></i>
                    </div>
                    <div>
                        <div class="font-medium text-gray-900">{{ row.name }}</div>
                        <div class="text-sm text-gray-600">{{ modules[row.key] ? `Status: ${capitalize(modules[row.key]!.status)}` : 'Belum dimulai' }}</div>
                    </div>
                </div>
                <a v-if="modules[row.key]" :href="`/${row.path}/${modules[row.key]!.id}`" class="text-green-600 hover:text-green-800" :title="`Buka ${row.name}`">
                    <i class="fas fa-external-link-alt"></i>
                </a>
                <a v-else-if="canCreate[row.key]" :href="createUrl(row.path)" class="text-blue-600 hover:text-blue-800" :title="`Mulai ${row.name}`">
                    <i class="fas fa-plus"></i>
                </a>
            </div>
            <div v-for="name in ['JALUR PIPA', 'PENYAMBUNGAN']" :key="name" class="flex items-center gap-3 rounded-lg border border-gray-200 bg-gray-50 p-4 opacity-60">
                <div class="flex h-8 w-8 items-center justify-center rounded-full bg-gray-300"><i class="fas fa-clock text-sm text-white"></i></div>
                <div>
                    <div class="font-medium text-gray-900">{{ name }}</div>
                    <div class="text-sm text-gray-600">Coming soon</div>
                </div>
            </div>
        </div>
    </SectionCard>
</template>
