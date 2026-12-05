<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import PdfPagesViewer from '@/shared/components/pdf/PdfPagesViewer.vue';
import SignaturePad from '@/shared/components/signature/SignaturePad.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import { useBaSignature } from '@/shared/composables/useBaSignature';
import { useToast } from '@/shared/composables/useToast';
import { defaultPreviewUrl, saveSignature } from '@/shared/services/baSignatureApi';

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
    if (!confirmed.value) return;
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

const pillClass = (active: boolean, done: boolean) =>
    active ? 'bg-aergas-navy text-white font-semibold' : done ? 'bg-aergas-orange/15 text-aergas-orange-dark font-semibold' : 'bg-gray-200 text-gray-600 font-medium';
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
                    <button type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/15 hover:bg-white/25" aria-label="Tutup" @click="close">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2 border-b border-gray-200 bg-gray-50 px-4 py-2 text-xs sm:px-5">
                <button type="button" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1" :class="pillClass(step === 1, step === 2)" @click="step = 1">
                    <span>1</span><span>Preview Dokumen</span>
                </button>
                <i class="fas fa-chevron-right text-gray-400"></i>
                <button type="button" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1" :class="pillClass(step === 2, false)" @click="goToSign">
                    <span>2</span><span>Tanda Tangan</span>
                </button>
                <a v-if="previewUrl" :href="previewUrl" target="_blank" rel="noopener" class="ml-auto inline-flex items-center gap-1.5 text-aergas-navy hover:underline">
                    <i class="fas fa-external-link-alt"></i><span class="hidden sm:inline">Buka di Tab Baru</span>
                </a>
            </div>
        </template>

        <div v-show="step === 1" class="flex min-h-0 flex-1 flex-col">
            <p class="shrink-0 px-4 pt-3 text-xs text-gray-600 sm:px-5 sm:text-sm">
                Pastikan pelanggan memeriksa isi <strong>{{ label }}</strong> di bawah ini sebelum menandatangani.
            </p>
            <PdfPagesViewer :src="previewUrl" />
            <label class="flex shrink-0 cursor-pointer items-start gap-2 border-t border-gray-200 px-4 py-3 text-xs text-gray-700 sm:px-5 sm:text-sm">
                <input v-model="confirmed" type="checkbox" class="mt-0.5 h-4 w-4 accent-[#049BD5]" />
                <span>Pelanggan telah membaca dan menyetujui isi <strong>{{ label }}</strong> untuk ditandatangani.</span>
            </label>
        </div>

        <div v-show="step === 2" class="flex-1 space-y-4 overflow-y-auto p-4 sm:p-5">
            <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                Tanda tangan ini berlaku <strong>khusus untuk {{ label }}</strong>. Setiap Berita Acara wajib ditandatangani secara terpisah oleh pelanggan.
            </div>
            <div>
                <label for="baSigSignerName" class="mb-1 block text-sm font-medium text-gray-700">Nama Penandatangan (Pelanggan)</label>
                <input id="baSigSignerName" v-model="signerName" type="text" placeholder="Nama lengkap pelanggan" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-aergas-orange focus:ring-aergas-orange" />
            </div>
            <div>
                <div class="mb-1 flex items-center justify-between">
                    <span class="text-sm font-medium text-gray-700">Area Tanda Tangan <span class="text-red-500">*</span></span>
                    <div class="flex gap-2 text-xs">
                        <button type="button" class="rounded-md border border-gray-300 px-2 py-1 hover:bg-gray-100" @click="pad?.undo()"><i class="fas fa-undo mr-1"></i>Undo</button>
                        <button type="button" class="rounded-md border border-gray-300 px-2 py-1 hover:bg-gray-100" @click="pad?.clear()"><i class="fas fa-eraser mr-1"></i>Hapus</button>
                    </div>
                </div>
                <SignaturePad ref="pad" placeholder="Bubuhkan tanda tangan pelanggan di sini" height-class="h-56" @change="error = ''" />
            </div>
            <p v-if="error" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>
        </div>

        <template #footer>
            <div class="flex w-full items-center justify-end gap-2">
                <button v-if="step === 2" type="button" class="mr-auto rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm text-gray-700 hover:bg-gray-100" @click="step = 1">
                    <i class="fas fa-arrow-left mr-1"></i>Dokumen
                </button>
                <button type="button" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm text-gray-700 hover:bg-gray-100" @click="close">Batal</button>
                <button
                    v-if="step === 1"
                    type="button"
                    :disabled="!confirmed"
                    class="rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                    @click="goToSign"
                >
                    Lanjut ke Tanda Tangan <i class="fas fa-arrow-right ml-1"></i>
                </button>
                <button
                    v-else
                    type="button"
                    :disabled="saving"
                    class="rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                    @click="save"
                >
                    <i class="fas mr-1" :class="saving ? 'fa-spinner fa-spin' : 'fa-save'"></i>{{ saving ? 'Menyimpan...' : 'Simpan Tanda Tangan' }}
                </button>
            </div>
        </template>
    </BaseModal>
</template>
