<script setup lang="ts">
import type { PhotoReviewCustomer } from '@/domains/approvals/types/photo-review';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';

// "Customer Information" block of the photo review page.

defineProps<{ customer: PhotoReviewCustomer }>();

function headline(value: string | null): string {
    return value ? value.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()) : '-';
}
</script>

<template>
    <SectionCard title="Customer Information" icon="user">
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
            <div>
                <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">Reference ID</div>
                <div class="font-semibold text-blue-700">{{ customer.reff_id_pelanggan }}</div>
            </div>
            <div>
                <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">Nama Pelanggan</div>
                <div class="font-semibold text-gray-900">{{ customer.nama_pelanggan ?? '-' }}</div>
            </div>
            <div>
                <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">No. Telepon</div>
                <a v-if="customer.no_telepon" :href="`tel:${customer.no_telepon}`" class="font-medium text-indigo-600 hover:text-indigo-800">
                    <i class="fas fa-phone mr-1"></i>{{ customer.no_telepon }}
                </a>
                <span v-else class="text-gray-400">-</span>
            </div>
            <div class="lg:col-span-3">
                <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">Alamat</div>
                <div class="font-medium text-gray-700">{{ customer.alamat ?? '-' }}</div>
            </div>
            <div>
                <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">Kelurahan</div>
                <div class="font-medium text-gray-700">{{ customer.kelurahan ?? '-' }}</div>
            </div>
            <div>
                <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">Padukuhan</div>
                <div class="font-medium text-gray-700">{{ customer.padukuhan ?? '-' }}</div>
            </div>
        </div>
        <div class="mt-6 grid grid-cols-1 gap-6 border-t border-gray-200 pt-6 md:grid-cols-3">
            <div>
                <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">Tanggal Registrasi</div>
                <div class="font-medium text-gray-700">{{ customer.tanggal_registrasi ?? '-' }}</div>
            </div>
            <div>
                <div class="mb-1 text-xs font-medium tracking-wide text-gray-500 uppercase">Status Customer</div>
                <StatusBadge :status="customer.status" :label="(customer.status ?? '-').toUpperCase()" />
            </div>
            <div>
                <div class="mb-1 text-xs font-medium tracking-wide text-gray-500 uppercase">Progress Status</div>
                <StatusBadge :status="customer.progress_status" :label="headline(customer.progress_status)" />
            </div>
        </div>
    </SectionCard>
</template>
