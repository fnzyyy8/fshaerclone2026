<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { deleteSignature, saveDrawnSignature, uploadSignature } from '@/domains/profile/services/profileApi';
import type { UserSignature } from '@/domains/profile/types/profile';
import SignatureImagePicker from '@/shared/components/signature/SignatureImagePicker.vue';
import SignaturePad from '@/shared/components/signature/SignaturePad.vue';
import SegmentedTabs from '@/shared/components/ui/SegmentedTabs.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// "Tanda Tangan Saya": the saved signature, and drawing or uploading a new one.
// Anchored as #signature-section (linked from Tugas Anda).

const props = defineProps<{ initial: UserSignature; ownerName: string }>();

const toast = useToast();
const { confirm } = useConfirm();

const signature = ref<UserSignature>(props.initial);
const mode = ref<'draw' | 'upload'>('draw');
const pad = ref<InstanceType<typeof SignaturePad> | null>(null);
const file = ref<File | null>(null);
const removeBackground = ref(true);
const busy = ref(false);
const error = ref('');

const tabs = [
    { key: 'draw' as const, label: 'Buat Tanda Tangan Baru', icon: 'fa-pen-nib' },
    { key: 'upload' as const, label: 'Upload Tanda Tangan', icon: 'fa-upload' },
];

async function save(): Promise<void> {
    error.value = '';
    if (mode.value === 'draw' && (!pad.value || pad.value.isEmpty)) return void (error.value = 'Silakan gambar tanda tangan Anda pada kanvas terlebih dahulu.');
    if (mode.value === 'upload' && !file.value) return void (error.value = 'Pilih file gambar tanda tangan terlebih dahulu.');

    busy.value = true;
    const result = mode.value === 'draw' ? await saveDrawnSignature(pad.value!.toDataUrl()) : await uploadSignature(file.value!, removeBackground.value);
    busy.value = false;
    if (!result.success || !result.data) return void (error.value = result.message ?? 'Gagal menyimpan tanda tangan.');

    signature.value = result.data;
    pad.value?.clear();
    file.value = null;
    toast.success(result.message ?? 'Tanda tangan berhasil disimpan.');
    router.reload({ only: ['layout'] });
}

async function remove(): Promise<void> {
    const ok = await confirm({
        title: 'Hapus Tanda Tangan?',
        text: 'Tanda tangan tersimpan di profil Anda akan dihapus. Dokumen yang sudah ditandatangani sebelumnya tidak terpengaruh.',
        confirmText: 'Ya, Hapus',
        cancelText: 'Batal',
        variant: 'danger',
    });
    if (!ok) return;
    busy.value = true;
    const result = await deleteSignature();
    busy.value = false;
    if (!result.success) return void toast.error(result.message ?? 'Gagal menghapus tanda tangan.');
    signature.value = { has_signature: false, image_url: null, updated_at: null };
    toast.success(result.message ?? 'Tanda tangan dihapus.');
}

const saveButton =
    'inline-flex items-center gap-2 rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-5 py-2.5 text-sm font-semibold text-white transition-all hover:shadow-md disabled:opacity-60';
</script>

<template>
    <div id="signature-section" class="rounded-lg border border-gray-200 bg-white p-6 shadow-xs">
        <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-linear-to-br from-aergas-navy to-aergas-orange text-white">
                    <i class="fas fa-signature text-lg"></i>
                </div>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Tanda Tangan Saya</h2>
                    <p class="text-xs text-gray-500 sm:text-sm">Digunakan otomatis untuk menandatangani dokumen Berita Acara (Dibuat oleh &amp; Pelaksana Tugas) di menu Tugas Anda.</p>
                </div>
            </div>
            <span
                class="inline-flex items-center gap-1.5 self-start rounded-full border px-3 py-1 text-xs font-semibold sm:self-auto"
                :class="signature.has_signature ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-700'"
            >
                <i class="fas" :class="signature.has_signature ? 'fa-check-circle' : 'fa-exclamation-circle'"></i>
                {{ signature.has_signature ? 'Tersimpan' : 'Belum Diatur' }}
            </span>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <div class="flex flex-col justify-between rounded-xl border border-gray-200 bg-gray-50/70 p-4 lg:col-span-5">
                <div>
                    <div class="mb-3 flex items-center justify-between">
                        <span class="text-xs font-semibold tracking-wide text-gray-600 uppercase">Tanda Tangan Aktif</span>
                        <span v-if="signature.updated_at" class="text-xs text-gray-500">Diperbarui {{ signature.updated_at }}</span>
                    </div>
                    <div class="flex h-44 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-white p-4">
                        <img v-if="signature.has_signature && signature.image_url" :src="signature.image_url" :alt="`Tanda Tangan ${ownerName}`" class="max-h-36 max-w-full object-contain" />
                        <div v-else class="text-center text-gray-400">
                            <i class="fas fa-pen-nib mb-2 text-3xl opacity-50"></i>
                            <p class="text-xs font-medium text-gray-500 sm:text-sm">Belum ada tanda tangan</p>
                            <p class="mt-0.5 text-xs text-gray-400">Buat baru atau upload gambar tanda tangan di samping.</p>
                        </div>
                    </div>
                </div>
                <div class="mt-4 flex items-center justify-between gap-2 border-t border-gray-200 pt-3">
                    <div class="truncate text-xs text-gray-500">Atas nama: <strong class="text-gray-800">{{ ownerName }}</strong></div>
                    <button
                        v-if="signature.has_signature"
                        type="button"
                        :disabled="busy"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50"
                        @click="remove"
                    >
                        <i class="fas fa-trash-alt"></i> Hapus
                    </button>
                </div>
            </div>

            <div class="lg:col-span-7">
                <SegmentedTabs v-model="mode" :tabs="tabs" class="mb-4 w-full sm:w-auto" @update:model-value="error = ''" />

                <div v-if="mode === 'draw'" class="space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold tracking-wide text-gray-600 uppercase">Kanvas Tanda Tangan</span>
                        <div class="flex items-center gap-1.5">
                            <button type="button" class="inline-flex items-center gap-1 rounded-lg bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-600 hover:bg-gray-200" @click="pad?.undo()">
                                <i class="fas fa-undo"></i> Undo
                            </button>
                            <button type="button" class="inline-flex items-center gap-1 rounded-lg bg-red-50 px-2.5 py-1.5 text-xs font-medium text-red-600 hover:bg-red-100" @click="pad?.clear()">
                                <i class="fas fa-eraser"></i> Bersihkan
                            </button>
                        </div>
                    </div>
                    <SignaturePad ref="pad" @change="error = ''" />
                    <div class="flex justify-end">
                        <button type="button" :disabled="busy" :class="saveButton" @click="save">
                            <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-save'"></i><span>{{ busy ? 'Menyimpan...' : 'Simpan Tanda Tangan' }}</span>
                        </button>
                    </div>
                </div>

                <div v-else class="space-y-3">
                    <SignatureImagePicker v-model="file" @error="(message) => (error = message)" />
                    <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-gray-200 bg-gray-50 p-3 select-none">
                        <input v-model="removeBackground" type="checkbox" class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded-sm accent-[#049BD5]" />
                        <span class="text-xs leading-relaxed text-gray-700">
                            <strong class="text-gray-900">Hapus latar belakang putih otomatis</strong> — disarankan untuk foto/scan tanda tangan di kertas putih agar hasilnya transparan dan rapi di dokumen PDF.
                        </span>
                    </label>
                    <div class="flex items-center justify-between gap-2">
                        <button v-if="file" type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-gray-100 px-3 py-2 text-xs font-medium text-gray-600 hover:bg-gray-200" @click="file = null">
                            <i class="fas fa-times"></i> Ganti File
                        </button>
                        <button type="button" :disabled="busy" class="ml-auto" :class="saveButton" @click="save">
                            <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-upload'"></i><span>{{ busy ? 'Mengupload...' : 'Upload & Simpan' }}</span>
                        </button>
                    </div>
                </div>

                <div v-if="error" class="mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700 sm:text-sm">{{ error }}</div>
            </div>
        </div>
    </div>
</template>
