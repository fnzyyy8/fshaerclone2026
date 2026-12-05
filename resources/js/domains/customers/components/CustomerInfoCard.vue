<script setup lang="ts">
import { computed } from 'vue';
import type { CustomerDetail } from '@/domains/customers/types/customer';
import { jenisLabel } from '@/domains/customers/utils/customer-format';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// Customer data grid on the detail page. Optional fields are hidden when empty.

const props = defineProps<{ customer: CustomerDetail }>();

function registeredAt(value: string | null): string {
    if (!value) return '-';
    const d = new Date(value);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

const fields = computed(() => {
    const c = props.customer;
    const rows: { label: string; value: string | null; optional?: boolean }[] = [
        { label: 'Nama Calon Pelanggan', value: c.nama_pelanggan },
        { label: 'No. Telepon', value: c.no_telepon },
        { label: 'No. KTP', value: c.no_ktp, optional: true },
        { label: 'Jenis Calon Pelanggan', value: jenisLabel(c.jenis_pelanggan) },
        { label: 'Kelurahan', value: c.kelurahan || 'Belum diisi' },
        { label: 'Kota/Kabupaten', value: c.kota_kabupaten, optional: true },
        { label: 'Kecamatan', value: c.kecamatan, optional: true },
        { label: 'Provinsi', value: c.provinsi, optional: true },
        { label: 'Padukuhan/Dusun', value: c.padukuhan || 'Belum diisi' },
        { label: 'RT', value: c.rt, optional: true },
        { label: 'RW', value: c.rw, optional: true },
        { label: 'Email', value: c.email, optional: true },
        { label: 'Tanggal Registrasi', value: registeredAt(c.tanggal_registrasi) },
    ];
    return rows.filter((row) => !row.optional || row.value);
});

const hasCoordinates = computed(() => Boolean(props.customer.latitude && props.customer.longitude));
</script>

<template>
    <SectionCard title="Informasi Calon Pelanggan">
        <dl class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
            <div>
                <dt class="text-sm font-medium text-gray-500">Reference ID</dt>
                <dd class="mt-1 text-sm text-gray-900">
                    <span class="font-medium">{{ customer.display_reff_id }}</span>
                    <span v-if="customer.display_reff_id !== customer.reff_id_pelanggan" class="ml-2 text-xs text-gray-500">({{ customer.reff_id_pelanggan }})</span>
                </dd>
            </div>
            <div v-for="field in fields" :key="field.label">
                <dt class="text-sm font-medium text-gray-500">{{ field.label }}</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ field.value }}</dd>
            </div>
            <div v-if="hasCoordinates" class="md:col-span-2 lg:col-span-3">
                <dt class="text-sm font-medium text-gray-500">Koordinat Lokasi</dt>
                <dd class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-900">
                    <span class="font-mono">{{ customer.latitude }}, {{ customer.longitude }}</span>
                    <span v-if="customer.coordinate_source" class="rounded-sm bg-blue-100 px-2 py-1 text-xs text-blue-800 capitalize">{{ customer.coordinate_source }}</span>
                    <a :href="`https://www.google.com/maps?q=${customer.latitude},${customer.longitude}`" target="_blank" rel="noopener" class="text-xs text-blue-600 hover:text-blue-800">
                        <i class="fas fa-external-link-alt mr-1"></i>Buka di Maps
                    </a>
                </dd>
            </div>
            <div class="md:col-span-2 lg:col-span-3">
                <dt class="text-sm font-medium text-gray-500">Alamat</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ customer.alamat }}</dd>
            </div>
            <div v-if="customer.keterangan" class="md:col-span-2 lg:col-span-3">
                <dt class="text-sm font-medium text-gray-500">Keterangan</dt>
                <dd class="mt-1 text-sm text-gray-900">{{ customer.keterangan }}</dd>
            </div>
        </dl>
    </SectionCard>
</template>
