<script setup lang="ts">
import { mdiImageRemove } from '@mdi/js';
import type { CustomerModules } from '@/domains/customers/types/customer';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// SK / SR / Gas In of the customer: a link to the record, or a "create" link
// when the user's role may start it. With canCancel (super admin) a record with documentation
// (photos, BA signatures, isometric drawing) also gets "Batalkan Dokumentasi"; the page asks
// for the reason. Deleting SK / SR / Gas In needs that first.

const props = defineProps<{ reffId: string; modules: CustomerModules; canCreate: Record<'sk' | 'sr' | 'gas_in', boolean>; canCancel?: boolean }>();
const emit = defineEmits<{ cancel: [module: 'sk' | 'sr' | 'gas_in'] }>();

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
                        <div class="text-sm text-gray-600">
                            {{ modules[row.key] ? `Status: ${capitalize(modules[row.key]!.status)} • ${modules[row.key]!.photos} foto` : 'Belum dimulai' }}
                        </div>
                    </div>
                </div>
                <div v-if="modules[row.key]" class="flex items-center gap-3">
                    <v-btn
                        v-if="canCancel && modules[row.key]!.documented"
                        size="small"
                        color="error"
                        variant="text"
                        :prepend-icon="mdiImageRemove"
                        @click="emit('cancel', row.key)"
                    >
                        Batalkan Dokumentasi
                    </v-btn>
                    <a :href="`/${row.path}/${modules[row.key]!.id}`" class="text-green-600 hover:text-green-800" :title="`Buka ${row.name}`">
                        <i class="fas fa-external-link-alt"></i>
                    </a>
                </div>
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
