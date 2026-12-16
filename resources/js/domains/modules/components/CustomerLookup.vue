<script setup lang="ts">
import { mdiAccount, mdiAlertCircle, mdiCheckCircle, mdiMagnify, mdiPhone } from '@mdi/js';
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
    /** InputModuleRegistry key (sk, sr, gas_in): warns about this module's missing BA templates. */
    moduleKey?: string;
}>();

// The customer signs the module's BA at the end: say up front when its template is missing.
const missingTemplates = computed(() => (props.moduleKey ? customer.value?.missing_ba_templates?.[props.moduleKey] : undefined) ?? []);

const reff = defineModel<string>('reff', { required: true });
const customer = defineModel<ReffCustomer | null>('customer', { required: true });

const message = ref('');
const searching = ref(false);
const messageClass = computed(() => (customer.value ? 'text-green-700' : 'text-red-600'));

// Location rows of the customer card; '-' for an empty value.
const details = computed(() => {
    const c = customer.value;
    if (!c) return [];
    const rtRw = [c.rt, c.rw].some((v) => v) ? `${c.rt || '-'} / ${c.rw || '-'}` : '-';
    return [
        { label: 'RT / RW', value: rtRw },
        { label: 'Padukuhan / Desa', value: c.padukuhan || '-' },
        { label: 'Kelurahan', value: c.kelurahan || '-' },
        { label: 'Kecamatan', value: c.kecamatan || '-' },
    ];
});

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
    <div class="space-y-4">
        <div>
            <div class="flex max-w-2xl items-stretch gap-2">
                <v-text-field
                    v-model="reff"
                    label="Reference ID"
                    placeholder="Ketik Reference ID"
                    density="comfortable"
                    hide-details
                    class="flex-1"
                    :prepend-inner-icon="mdiMagnify"
                    @keydown.enter.prevent="search"
                />
                <v-btn color="primary" variant="flat" height="auto" min-width="96" :loading="searching" @click="search">Cari</v-btn>
            </div>
            <p v-if="message" class="mt-1.5 flex items-center gap-1 text-xs" :class="messageClass">
                <v-icon :icon="customer ? mdiCheckCircle : mdiAlertCircle" size="14" />
                {{ message }}
            </p>
        </div>

        <template v-if="customer">
            <v-alert v-if="customer.status === 'batal'" type="error" variant="tonal" title="Customer Dibatalkan">
                Customer ini memiliki status "batal" dan tidak dapat melanjutkan ke modul {{ moduleLabel }}. Silakan hubungi admin untuk informasi lebih lanjut.
            </v-alert>

            <v-alert v-for="text in missingTemplates" :key="text" type="warning" variant="tonal" density="compact">
                {{ text }} Data tetap bisa disimpan, tetapi pelanggan belum bisa menandatangani BA ini.
            </v-alert>

            <div class="overflow-hidden rounded-lg border border-gray-200">
                <!-- Who: name, Reff ID, phone and SPK. -->
                <div class="flex flex-wrap items-center gap-4 bg-gray-50 px-4 py-3">
                    <v-avatar color="primary" variant="tonal" size="44"><v-icon :icon="mdiAccount" /></v-avatar>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-base font-semibold text-gray-900">{{ customer.nama_pelanggan || '-' }}</div>
                        <div class="mt-0.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-600">
                            <span class="font-mono">{{ customer.reff_id_pelanggan }}</span>
                            <span class="inline-flex items-center gap-1"><v-icon :icon="mdiPhone" size="14" />{{ customer.no_telepon || '-' }}</span>
                        </div>
                    </div>
                    <div class="text-right">
                        <div class="text-xs text-gray-500">SPK</div>
                        <div class="text-sm font-medium text-gray-800">{{ customer.spk || '-' }}</div>
                    </div>
                </div>

                <!-- Where: full address, then its parts. -->
                <div class="space-y-3 px-4 py-3">
                    <div>
                        <div class="text-xs text-gray-500">Alamat</div>
                        <div class="text-sm font-medium text-gray-900">{{ customer.alamat || '-' }}</div>
                    </div>
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-3 md:grid-cols-4">
                        <div v-for="item in details" :key="item.label">
                            <dt class="text-xs text-gray-500">{{ item.label }}</dt>
                            <dd class="text-sm font-medium text-gray-900">{{ item.value }}</dd>
                        </div>
                    </dl>
                </div>
            </div>
        </template>
    </div>
</template>
