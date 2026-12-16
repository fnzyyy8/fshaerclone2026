<script setup lang="ts">
import { mdiCheck, mdiDelete, mdiDotsVertical, mdiEye, mdiMeterGas, mdiPencil, mdiPipeValve, mdiStove, mdiWhatsapp } from '@mdi/js';
import type { CustomerListItem, CustomerPermissions } from '@/domains/customers/types/customer';
import { moduleUrl } from '@/domains/customers/utils/customer-format';

// "⋮" menu of a customer row: Vuetify VMenu (rendered in <body>, so the table does
// not clip it; it flips upwards near the bottom of the screen and closes on an
// outside click, Esc or picking an item). Icons are MDI SVG paths (@mdi/js).
// Groups: SK, SR, Gas In | Detail, Edit, Hapus | Salin Pesan WA | Validate.
// disabled: the list is loading (usePageLoading), so the menu cannot open.

defineProps<{ customer: CustomerListItem; can: CustomerPermissions; disabled?: boolean }>();
const emit = defineEmits<{ validate: []; delete: []; copyWhatsapp: [] }>();
</script>

<template>
    <v-menu location="bottom end" scroll-strategy="close" :disabled="disabled">
        <template #activator="{ props: activator }">
            <v-btn
                v-bind="activator"
                :icon="mdiDotsVertical"
                variant="text"
                size="small"
                density="comfortable"
                aria-label="Menu Aksi"
                class="text-gray-500"
                :disabled="disabled"
            />
        </template>

        <!-- Each item sets one base-color, so its icon and text share it. -->
        <v-list density="compact" min-width="192" class="row-menu">
            <v-list-item
                :href="moduleUrl('sk', customer.sk_data, customer.reff_id_pelanggan)"
                :title="customer.sk_data ? 'Edit SK' : 'Buat SK'"
                :prepend-icon="mdiStove"
                base-color="primary"
            />
            <v-list-item
                :href="moduleUrl('sr', customer.sr_data, customer.reff_id_pelanggan)"
                :title="customer.sr_data ? 'Edit SR' : 'Buat SR'"
                :prepend-icon="mdiPipeValve"
                base-color="primary"
            />
            <v-list-item
                :href="moduleUrl('gas-in', customer.gas_in_data, customer.reff_id_pelanggan)"
                :title="customer.gas_in_data ? 'Edit Gas In' : 'Buat Gas In'"
                :prepend-icon="mdiMeterGas"
                base-color="primary"
            />

            <v-divider class="my-1 border-gray-200" opacity="1" />

            <v-list-item
                :href="`/customers/${customer.reff_id_pelanggan}`"
                title="Detail"
                :prepend-icon="mdiEye"
                base-color="neutral"
            />
            <v-list-item
                v-if="can.edit"
                :href="`/customers/${customer.reff_id_pelanggan}/edit`"
                title="Edit"
                :prepend-icon="mdiPencil"
                base-color="warning"
            />
            <v-list-item v-if="can.delete" title="Hapus" :prepend-icon="mdiDelete" base-color="error" @click="emit('delete')" />

            <template v-if="can.copyWhatsapp">
                <v-divider class="my-1 border-gray-200" opacity="1" />
                <v-list-item title="Salin Pesan WA" :prepend-icon="mdiWhatsapp" base-color="success" @click="emit('copyWhatsapp')" />
            </template>

            <template v-if="customer.status === 'pending'">
                <v-divider class="my-1 border-gray-200" opacity="1" />
                <v-list-item title="Validate" :prepend-icon="mdiCheck" base-color="success" @click="emit('validate')" />
            </template>
        </v-list>
    </v-menu>
</template>

<style scoped>
/* Vuetify dims list icons (medium emphasis); keep them as strong as the text. */
.row-menu :deep(.v-list-item__prepend > .v-icon) {
    opacity: 1;
}
</style>
