<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import PdfPagesViewer from '@/shared/components/pdf/PdfPagesViewer.vue';
import SignaturePad from '@/shared/components/signature/SignaturePad.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import { useBaSignature } from '@/shared/composables/useBaSignature';
import { useToast } from '@/shared/composables/useToast';
import { defaultPreviewUrl, saveSignature } from '@/shared/services/baSignatureApi';
import { pdfTabUrl } from '@/shared/utils/pdf-tab';

// Two steps: 1) the customer reads the BA (PDF preview), 2) the customer signs.
// Opened through useBaSignature().open(); mounted once in AppLayout.

const { current, close, notifyUpdated } = useBaSignature();
const toast = useToast();

const step = ref<1 | 2>(1);
const confirmed = ref(false);
const signerName = ref('');
const error = ref('');
const saving = ref(false);
const pad = ref<InstanceType<typeof SignaturePad> | null>(null);
const viewer = ref<InstanceType<typeof PdfPagesViewer> | null>(null);
// No BA to sign while the document cannot be shown (e.g. template not uploaded).
const blocked = computed(() => !!viewer.value?.warning);

const isOpen = computed({
    get: () => current.value !== null,
    set: (value) => value || close(),
});

const label = computed(() => current.value?.baLabel || current.value?.baType.toUpperCase() || 'Berita Acara');
const previewUrl = computed(() => (current.value ? current.value.previewUrl || defaultPreviewUrl(current.value.reffId, current.value.baType) : null));
const subtitle = computed(() => (current.value ? `Reff ID: ${current.value.reffId}${current.value.customerName ? ` • ${current.value.customerName}` : ''}` : ''));

watch(current, (request) => {
    if (!request) return;
    step.value = 1;
    confirmed.value = false;
    signerName.value = request.customerName ?? '';
    error.value = '';
    pad.value?.clear();
});

function goToSign(): void {
    if (!confirmed.value || blocked.value) return;
    step.value = 2;
}

async function save(): Promise<void> {
    const request = current.value;
    if (!request || !pad.value) return;
    if (pad.value.isEmpty) {
        error.value = 'Silakan bubuhkan tanda tangan pelanggan terlebih dahulu.';
        return;
    }

    saving.value = true;
    error.value = '';
    const result = await saveSignature(request.reffId, request.baType, {
        signature: pad.value.toDataUrl(),
        signer_name: signerName.value.trim(),
        signer_role: request.signerRole ?? 'pelanggan',
    });
    saving.value = false;

    if (!result.success) {
        error.value = result.message || 'Gagal menyimpan tanda tangan.';
        return;
    }

    toast.success(result.message || 'Tanda tangan berhasil disimpan.');
    notifyUpdated(request.reffId, request.baType, result.data ?? null);
    close();
    request.onSigned?.(result.data ?? null);
}

// Step chips: current step solid blue, a finished step green, the next one grey.
const pillColor = (active: boolean, done: boolean) => (active ? 'primary' : done ? 'secondary' : 'neutral');
</script>

<template>
    <BaseModal v-model:open="isOpen" :size="step === 1 ? 'xl' : 'lg'" full-height :title="label">
        <template #header>
            <div class="shrink-0 bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-3 text-white sm:px-5">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="truncate text-sm font-semibold sm:text-base"><i class="fas fa-file-signature mr-2"></i>{{ label }}</h3>
                        <p class="mt-0.5 truncate text-xs text-white/90">{{ subtitle }}</p>
                    </div>
                    <v-btn aria-label="Tutup" icon variant="text" color="white" size="small" class="shrink-0" @click="close"><i class="fas fa-times"></i></v-btn>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2 border-b border-gray-200 bg-gray-50 px-4 py-2 text-xs sm:px-5">
                <v-chip size="small" :color="pillColor(step === 1, step === 2)" :variant="step === 1 ? 'flat' : 'tonal'" @click="step = 1">1 · Preview Dokumen</v-chip>
                <i class="fas fa-chevron-right text-gray-400"></i>
                <v-chip size="small" :color="pillColor(step === 2, false)" :variant="step === 2 ? 'flat' : 'tonal'" @click="goToSign">2 · Tanda Tangan</v-chip>
                <a v-if="previewUrl" :href="pdfTabUrl(previewUrl, label)" target="_blank" rel="noopener" class="ml-auto inline-flex items-center gap-1.5 text-aergas-navy hover:underline">
                    <i class="fas fa-external-link-alt"></i><span class="hidden sm:inline">Buka di Tab Baru</span>
                </a>
            </div>
        </template>

        <div v-show="step === 1" class="flex min-h-0 flex-1 flex-col">
            <p class="shrink-0 px-4 pt-3 text-xs text-gray-600 sm:px-5 sm:text-sm">
                Pastikan pelanggan memeriksa isi <strong>{{ label }}</strong> di bawah ini sebelum menandatangani.
            </p>
            <PdfPagesViewer ref="viewer" :src="previewUrl" />
            <label v-if="!blocked" class="flex shrink-0 cursor-pointer items-center gap-2 border-t border-gray-200 px-4 py-3 text-xs text-gray-700 sm:px-5 sm:text-sm">
                <v-checkbox-btn v-model="confirmed" color="primary" density="compact" class="w-auto! flex-none! grow-0!" />
                <span>Pelanggan telah membaca dan menyetujui isi <strong>{{ label }}</strong> untuk ditandatangani.</span>
            </label>
        </div>

        <div v-show="step === 2" class="flex-1 space-y-4 overflow-y-auto p-4 sm:p-5">
            <v-alert type="warning" variant="tonal" density="compact" class="text-xs">
                Tanda tangan ini berlaku <strong>khusus untuk {{ label }}</strong>. Setiap Berita Acara wajib ditandatangani secara terpisah oleh pelanggan.
            </v-alert>
            <v-text-field v-model="signerName" label="Nama Penandatangan (Pelanggan)" placeholder="Nama lengkap pelanggan" />
            <div>
                <div class="mb-1 flex items-center justify-between">
                    <span class="text-sm font-medium text-gray-700">Area Tanda Tangan <span class="text-red-500">*</span></span>
                    <div class="flex gap-2 text-xs">
                        <v-btn @click="pad?.undo()" size="small" color="neutral" variant="tonal"><i class="fas fa-undo mr-1"></i>Undo</v-btn>
                        <v-btn @click="pad?.clear()" size="small" color="neutral" variant="tonal"><i class="fas fa-eraser mr-1"></i>Hapus</v-btn>
                    </div>
                </div>
                <SignaturePad ref="pad" placeholder="Bubuhkan tanda tangan pelanggan di sini" height-class="h-56" @change="error = ''" />
            </div>
            <p v-if="error" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
        </div>

        <template #footer>
            <div class="flex w-full items-center justify-end gap-2">
                <v-btn v-if="step === 2" @click="step = 1" color="neutral" variant="outlined" class="mr-auto">
                    <i class="fas fa-arrow-left mr-1"></i>Dokumen
                </v-btn>
                <v-btn @click="close" color="neutral" variant="outlined">Batal</v-btn>
                <v-btn v-if="step === 1" :disabled="!confirmed || blocked" @click="goToSign" color="primary" variant="flat">
                    Lanjut ke Tanda Tangan <i class="fas fa-arrow-right ml-1"></i>
                </v-btn>
                <v-btn v-else="" :disabled="saving" @click="save" color="primary" variant="flat">
                    <i class="fas mr-1" :class="saving ? 'fa-spinner fa-spin' : 'fa-save'"></i>{{ saving ? 'Menyimpan...' : 'Simpan Tanda Tangan' }}
                </v-btn>
            </div>
        </template>
    </BaseModal>
</template>
