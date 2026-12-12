<script setup lang="ts">
import { mdiEmailOutline, mdiMapMarkerOutline, mdiPhoneOutline } from '@mdi/js';
import type { ModuleCustomer } from '@/domains/modules/types/record';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';

// The customer of a module record, with a link to the customer detail page.

defineProps<{ customer: ModuleCustomer }>();
</script>

<template>
    <SectionCard title="Informasi Pelanggan" icon="user">
        <template #actions>
            <v-btn :href="customer.url" variant="text" color="primary" size="small">Lihat pelanggan</v-btn>
        </template>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div>
                <div class="text-xs text-gray-500">Nama Pelanggan</div>
                <div class="mt-1 font-medium text-gray-900">{{ customer.nama_pelanggan }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">No. Telepon</div>
                <v-btn v-if="customer.no_telepon" :href="`tel:${customer.no_telepon}`" :prepend-icon="mdiPhoneOutline" variant="text" color="primary" size="small" class="-ml-2">
                    {{ customer.no_telepon }}
                </v-btn>
                <div v-else class="mt-1 text-gray-400">-</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Email</div>
                <v-btn v-if="customer.email" :href="`mailto:${customer.email}`" :prepend-icon="mdiEmailOutline" variant="text" color="primary" size="small" class="-ml-2 normal-case">
                    {{ customer.email }}
                </v-btn>
                <div v-else class="mt-1 text-gray-400">-</div>
            </div>
            <div class="md:col-span-3">
                <div class="text-xs text-gray-500">Alamat Lengkap</div>
                <div class="mt-1 text-gray-900">{{ customer.alamat ?? '-' }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Kelurahan</div>
                <div class="mt-1 flex items-center gap-1 text-gray-900">
                    <v-icon v-if="customer.kelurahan" :icon="mdiMapMarkerOutline" size="16" color="primary" />{{ customer.kelurahan ?? '-' }}
                </div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Padukuhan</div>
                <div class="mt-1 text-gray-900">{{ customer.padukuhan ?? '-' }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Tanggal Registrasi</div>
                <div class="mt-1 text-gray-900">{{ customer.tanggal_registrasi ?? '-' }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Status Pelanggan</div>
                <div class="mt-1"><StatusBadge :status="customer.status" /></div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Progress</div>
                <div class="mt-1"><StatusBadge :status="customer.progress_status" /></div>
            </div>
        </div>
    </SectionCard>
</template>
