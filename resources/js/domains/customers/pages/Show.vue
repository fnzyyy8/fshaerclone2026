<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { ref } from 'vue';
import CustomerInfoCard from '@/domains/customers/components/CustomerInfoCard.vue';
import CustomerModuleStatus from '@/domains/customers/components/CustomerModuleStatus.vue';
import CustomerProgress from '@/domains/customers/components/CustomerProgress.vue';
import CustomerReviewDialog from '@/domains/customers/components/CustomerReviewDialog.vue';
import GasInBaPreviewModal from '@/domains/customers/components/GasInBaPreviewModal.vue';
import { deleteCustomer, rejectCustomer, validateCustomerWithNotes } from '@/domains/customers/services/customerApi';
import type { CustomerActivity, CustomerDetail, CustomerDetailPermissions, CustomerDetailStats, CustomerModules } from '@/domains/customers/types/customer';
import { customerStatusClass } from '@/domains/customers/utils/customer-format';
import { buildWhatsappMessage, copyText } from '@/domains/customers/utils/whatsapp-message';
import BaSignatureCard from '@/shared/components/ba-signature/BaSignatureCard.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import { useBaSignature } from '@/shared/composables/useBaSignature';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';
import type { BaSignatureStatusMap } from '@/shared/types/ba-signature';

const props = defineProps<{
    customer: CustomerDetail;
    modules: CustomerModules;
    signatures: BaSignatureStatusMap;
    activities: CustomerActivity[];
    stats: CustomerDetailStats;
    can: CustomerDetailPermissions;
}>();

setLayoutProps({ title: 'Detail Calon Pelanggan' });

const toast = useToast();
const { confirm } = useConfirm();
const { requireSignatureAndRun } = useBaSignature();

const reviewMode = ref<'validate' | 'reject' | null>(null);
const reviewing = ref(false);
const baPreviewOpen = ref(false);

const btn = 'inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-medium text-white transition-colors';
const contact = 'flex items-center gap-3 rounded-lg p-3 transition-colors';

const capitalize = (value: string | null) => (value ? value.charAt(0).toUpperCase() + value.slice(1) : '');
const phoneDigits = (props.customer.no_telepon ?? '').replace(/[^0-9]/g, '');

async function copyWhatsapp(): Promise<void> {
    try {
        await copyText(buildWhatsappMessage(props.customer));
        toast.success('Pesan WhatsApp berhasil disalin! Tinggal paste di WhatsApp.');
    } catch {
        toast.error('Gagal menyalin pesan WhatsApp.');
    }
}

function previewBaGasIn(): void {
    void requireSignatureAndRun(
        { reffId: props.customer.reff_id_pelanggan, baType: 'ba_gas_in', baLabel: 'Berita Acara Gas In', customerName: props.customer.nama_pelanggan },
        () => (baPreviewOpen.value = true),
    );
}

async function submitReview(notes: string): Promise<void> {
    const reffId = props.customer.reff_id_pelanggan;
    const isReject = reviewMode.value === 'reject';
    reviewing.value = true;
    const result = isReject ? await rejectCustomer(reffId, notes) : await validateCustomerWithNotes(reffId, notes);
    reviewing.value = false;

    if (!result.success) {
        toast.error(result.message ?? 'Gagal memproses calon pelanggan');
        return;
    }
    reviewMode.value = null;
    toast.success(result.message ?? (isReject ? 'Calon pelanggan berhasil ditolak' : 'Calon pelanggan berhasil divalidasi'));
    router.reload();
}

async function remove(): Promise<void> {
    const ok = await confirm({
        title: 'Hapus Calon Pelanggan?',
        text: `Data ${props.customer.nama_pelanggan} (${props.customer.reff_id_pelanggan}) akan dihapus permanen.`,
        confirmText: 'Ya, Hapus',
        variant: 'danger',
    });
    if (!ok) return;

    const result = await deleteCustomer(props.customer.reff_id_pelanggan);
    if (!result.success) {
        toast.error(result.message ?? 'Gagal menghapus calon pelanggan.');
        return;
    }
    toast.success(result.message ?? 'Calon pelanggan berhasil dihapus.');
    router.visit(typeof result.redirect === 'string' ? result.redirect : '/customers');
}
</script>

<template>
    <Head :title="`Detail ${customer.nama_pelanggan}`" />

    <div class="space-y-6">
        <PageHeader :title="customer.nama_pelanggan" back-url="/customers">
            <template #subtitle>
                <span class="font-medium text-gray-800">{{ customer.display_reff_id }}</span>
                <span v-if="customer.display_reff_id !== customer.reff_id_pelanggan" class="ml-1 text-xs text-gray-500">(Original: {{ customer.reff_id_pelanggan }})</span>
            </template>
            <template #badges>
                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold sm:text-sm" :class="customerStatusClass(customer.status)">{{ capitalize(customer.status) }}</span>
                <span class="inline-flex rounded-full bg-aergas-orange/10 px-2.5 py-0.5 text-xs font-medium text-aergas-orange sm:text-sm">
                    {{ capitalize(customer.progress_status) }} ({{ customer.progress_percentage }}%)
                </span>
            </template>
            <template v-if="can.copyWhatsapp || can.previewBaGasIn || can.manage || can.delete" #actions>
                <button v-if="can.copyWhatsapp" type="button" :class="[btn, 'bg-green-600 hover:bg-green-700']" @click="copyWhatsapp"><i class="fab fa-whatsapp"></i>Salin Pesan WA</button>
                <button v-if="can.previewBaGasIn" type="button" :class="[btn, 'bg-purple-600 hover:bg-purple-700']" @click="previewBaGasIn"><i class="fas fa-eye"></i>Preview BA</button>
                <template v-if="can.manage">
                    <template v-if="customer.status === 'pending'">
                        <button type="button" :class="[btn, 'bg-green-600 hover:bg-green-700']" @click="reviewMode = 'validate'"><i class="fas fa-check"></i>Validate</button>
                        <button type="button" :class="[btn, 'bg-red-600 hover:bg-red-700']" @click="reviewMode = 'reject'"><i class="fas fa-times"></i>Reject</button>
                    </template>
                    <Link :href="`/customers/${customer.reff_id_pelanggan}/edit`" :class="[btn, 'bg-aergas-navy hover:bg-aergas-navy-dark']"><i class="fas fa-edit"></i>Edit</Link>
                </template>
                <button v-if="can.delete" type="button" :class="[btn, 'bg-red-600 hover:bg-red-700']" @click="remove"><i class="fas fa-trash-alt"></i>Hapus</button>
            </template>
        </PageHeader>

        <div v-if="customer.status === 'batal'" class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4">
            <i class="fas fa-exclamation-triangle text-xl text-red-400"></i>
            <div class="text-sm text-red-700">
                <h3 class="font-medium text-red-800">Calon Pelanggan Dibatalkan</h3>
                <p class="mt-2">Calon pelanggan ini telah dibatalkan dan tidak dapat melanjutkan ke proses berikutnya (SK, SR, Gas In).</p>
                <p v-if="customer.keterangan" class="mt-1"><strong>Alasan:</strong> {{ customer.keterangan }}</p>
            </div>
        </div>

        <BaSignatureCard
            :reff-id="customer.reff_id_pelanggan"
            :customer-name="customer.nama_pelanggan"
            :statuses="signatures"
            :can-cancel="can.cancelSignature"
            title="Tanda Tangan Pelanggan — Semua Berita Acara"
        />

        <CustomerProgress :progress-status="customer.progress_status" :percentage="customer.progress_percentage" />

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <CustomerInfoCard :customer="customer" />
                <CustomerModuleStatus
                    :reff-id="customer.reff_id_pelanggan"
                    :modules="modules"
                    :can-create="{ sk: can.createSk, sr: can.createSr, gas_in: can.createGasIn }"
                />
                <SectionCard v-if="activities.length" title="Aktivitas Terbaru">
                    <ul class="space-y-3">
                        <li v-for="log in activities" :key="log.id" class="flex items-start gap-3">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-aergas-orange"></span>
                            <div class="min-w-0 text-sm">
                                <p class="text-gray-900">{{ log.description || log.action }}</p>
                                <p class="text-xs text-gray-500">{{ log.model_type }} • {{ log.user }} • {{ log.time }}</p>
                            </div>
                        </li>
                    </ul>
                </SectionCard>
            </div>

            <div class="space-y-6">
                <SectionCard title="Statistik">
                    <dl class="space-y-4 text-sm">
                        <div class="flex justify-between"><dt class="text-gray-600">Total Photos</dt><dd class="font-medium text-gray-900">{{ stats.photos_total }}</dd></div>
                        <div class="flex justify-between"><dt class="text-gray-600">Approved Photos</dt><dd class="font-medium text-green-600">{{ stats.photos_approved }}</dd></div>
                        <div class="flex justify-between"><dt class="text-gray-600">Pending Photos</dt><dd class="font-medium text-yellow-600">{{ stats.photos_pending }}</dd></div>
                        <div class="flex justify-between"><dt class="text-gray-600">Days Since Registration</dt><dd class="font-medium text-gray-900">{{ stats.days_since_registration }}</dd></div>
                    </dl>
                </SectionCard>

                <SectionCard v-if="customer.no_telepon || customer.alamat" title="Kontak">
                    <div class="space-y-3">
                        <template v-if="phoneDigits">
                            <a :href="`tel:${customer.no_telepon}`" :class="[contact, 'bg-green-50 text-green-700 hover:bg-green-100']"><i class="fas fa-phone"></i>{{ customer.no_telepon }}</a>
                            <a :href="`https://wa.me/${phoneDigits}`" target="_blank" rel="noopener" :class="[contact, 'bg-green-50 text-green-700 hover:bg-green-100']"><i class="fab fa-whatsapp"></i>WhatsApp</a>
                        </template>
                        <a
                            v-if="customer.alamat"
                            :href="`https://maps.google.com?q=${encodeURIComponent(customer.alamat)}`"
                            target="_blank"
                            rel="noopener"
                            :class="[contact, 'bg-blue-50 text-blue-700 hover:bg-blue-100']"
                        >
                            <i class="fas fa-map-marker-alt"></i>View on Maps
                        </a>
                    </div>
                </SectionCard>
            </div>
        </div>

        <CustomerReviewDialog :mode="reviewMode" :processing="reviewing" @close="reviewMode = null" @submit="submitReview" />
        <GasInBaPreviewModal v-model:open="baPreviewOpen" :reff-id="customer.reff_id_pelanggan" :subtitle="`${customer.display_reff_id} - ${customer.nama_pelanggan}`" />
    </div>
</template>
