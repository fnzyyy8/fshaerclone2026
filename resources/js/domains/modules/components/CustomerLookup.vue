<script setup lang="ts">
import { mdiMagnify } from '@mdi/js';
import { computed, onMounted, ref } from 'vue';
import { findCustomer } from '@/domains/modules/services/moduleFormApi';
import type { ReffCustomer } from '@/domains/modules/types/form';

// "Informasi Customer" of a create page: type a Reference ID, press Cari, and the
// customer (customers.validate-reff) fills `customer`. A customer still pending
// validation, or not found, leaves it null.

const props = defineProps<{
    /** customers.validate-reff URL with "__REFF__" in place of the id. */
    urlTemplate: string;
    moduleLabel: string;
}>();

const reff = defineModel<string>('reff', { required: true });
const customer = defineModel<ReffCustomer | null>('customer', { required: true });

const message = ref('');
const searching = ref(false);
const messageClass = computed(() => (!message.value ? 'text-gray-500' : customer.value ? 'text-green-600' : 'text-red-600'));

async function search(): Promise<void> {
    customer.value = null;
    message.value = '';
    const value = reff.value.trim().toUpperCase();
    if (!value) {
        message.value = 'Masukkan Reference ID terlebih dahulu.';
        return;
    }

    searching.value = true;
    const result = await findCustomer<ReffCustomer>(props.urlTemplate, value);
    searching.value = false;

    if (result.success && result.data?.status === 'pending') {
        // Not validated yet: SK / SR / Gas In may not be made for it.
        message.value = 'Pelanggan belum divalidasi. Minta Admin/Super Admin memvalidasi pelanggan ini terlebih dahulu.';
    } else if (result.success && result.data) {
        customer.value = result.data;
        reff.value = result.data.reff_id_pelanggan || value;
        message.value = 'Pelanggan ditemukan.';
    } else {
        message.value = 'Pelanggan tidak ditemukan.';
    }
}

// Opened with ?reff_id=...: look it up straight away.
onMounted(() => {
    if (reff.value) void search();
});
</script>

<template>
    <div class="space-y-3">
        <div class="flex flex-col gap-3 md:flex-row md:items-start">
            <v-text-field v-model="reff" label="Reference ID" placeholder="Ketik Reference ID…" class="flex-1" :messages="message || undefined" @keydown.enter.prevent="search">
                <template #message>
                    <span :class="messageClass">{{ message }}</span>
                </template>
            </v-text-field>
            <v-btn color="primary" variant="flat" height="48" :prepend-icon="mdiMagnify" :loading="searching" @click="search">Cari</v-btn>
        </div>

        <template v-if="customer">
            <v-alert v-if="customer.status === 'batal'" type="error" variant="tonal" title="Customer Dibatalkan">
                Customer ini memiliki status "batal" dan tidak dapat melanjutkan ke modul {{ moduleLabel }}. Silakan hubungi admin untuk informasi lebih lanjut.
            </v-alert>

            <div class="grid grid-cols-1 gap-4 rounded-sm border bg-gray-50 p-4 md:grid-cols-2">
                <div>
                    <div class="text-xs text-gray-500">Nama Pelanggan</div>
                    <div class="font-medium">{{ customer.nama_pelanggan }}</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500">No. Telepon</div>
                    <div class="font-medium">{{ customer.no_telepon || '-' }}</div>
                </div>
                <div class="md:col-span-2">
                    <div class="text-xs text-gray-500">Alamat</div>
                    <div class="font-medium">{{ customer.alamat || '-' }}</div>
                    <div class="mt-1 text-sm text-gray-600">
                        <span class="mr-4">Kelurahan: <b>{{ customer.kelurahan || '-' }}</b></span>
                        <span>Padukuhan: <b>{{ customer.padukuhan || '-' }}</b></span>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
