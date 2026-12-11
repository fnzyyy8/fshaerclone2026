<script setup lang="ts">
import { mdiAlertCircle, mdiCheckCircle, mdiClose, mdiContentSave, mdiDelete, mdiEraser, mdiUndo, mdiUpload } from '@mdi/js';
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

</script>

<template>
    <v-card id="signature-section" variant="flat" rounded="lg" border class="p-6! shadow-xs">
        <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <v-avatar size="40" rounded="lg" color="primary" variant="tonal"><i class="fas fa-signature text-lg"></i></v-avatar>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Tanda Tangan Saya</h2>
                    <p class="text-xs text-gray-500 sm:text-sm">Digunakan otomatis untuk menandatangani dokumen Berita Acara (Dibuat oleh &amp; Pelaksana Tugas) di menu Tugas Anda.</p>
                </div>
            </div>
            <v-chip
                size="small"
                variant="tonal"
                :color="signature.has_signature ? 'success' : 'warning'"
                :prepend-icon="signature.has_signature ? mdiCheckCircle : mdiAlertCircle"
                class="self-start font-semibold sm:self-auto"
            >
                {{ signature.has_signature ? 'Tersimpan' : 'Belum Diatur' }}
            </v-chip>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            <div class="flex flex-col justify-between rounded-xl border border-gray-200 bg-gray-50/70 p-4 lg:col-span-5">
                <div>
                    <div class="mb-3 flex items-center justify-between">
                        <span class="text-xs font-semibold tracking-wide text-gray-600 uppercase">Tanda Tangan Aktif</span>
                        <span v-if="signature.updated_at" class="text-xs text-gray-500">Diperbarui {{ signature.updated_at }}</span>
                    </div>
                    <v-card variant="flat" rounded="lg" border class="flex! h-44 items-center justify-center overflow-hidden! p-4! shadow-xs">
                        <img v-if="signature.has_signature && signature.image_url" :src="signature.image_url" :alt="`Tanda Tangan ${ownerName}`" class="max-h-36 max-w-full object-contain" />
                        <div v-else class="text-center text-gray-400">
                            <i class="fas fa-pen-nib mb-2 text-3xl opacity-50"></i>
                            <p class="text-xs font-medium text-gray-500 sm:text-sm">Belum ada tanda tangan</p>
                            <p class="mt-0.5 text-xs text-gray-400">Buat baru atau upload gambar tanda tangan di samping.</p>
                        </div>
                    </v-card>
                </div>
                <div class="mt-4 flex items-center justify-between gap-2 border-t border-gray-200 pt-3">
                    <div class="truncate text-xs text-gray-500">Atas nama: <strong class="text-gray-800">{{ ownerName }}</strong></div>
                    <v-btn v-if="signature.has_signature" variant="outlined" color="error" size="small" :prepend-icon="mdiDelete" :disabled="busy" @click="remove">Hapus</v-btn>
                </div>
            </div>

            <div class="lg:col-span-7">
                <SegmentedTabs v-model="mode" :tabs="tabs" class="mb-4 w-full sm:w-auto" @update:model-value="error = ''" />

                <div v-if="mode === 'draw'" class="space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold tracking-wide text-gray-600 uppercase">Kanvas Tanda Tangan</span>
                        <div class="flex items-center gap-1.5">
                            <v-btn variant="tonal" color="neutral" size="small" :prepend-icon="mdiUndo" @click="pad?.undo()">Undo</v-btn>
                            <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiEraser" @click="pad?.clear()">Bersihkan</v-btn>
                        </div>
                    </div>
                    <SignaturePad ref="pad" @change="error = ''" />
                    <div class="flex justify-end">
                        <v-btn color="primary" variant="flat" :prepend-icon="mdiContentSave" :loading="busy" @click="save">Simpan Tanda Tangan</v-btn>
                    </div>
                </div>

                <div v-else class="space-y-3">
                    <SignatureImagePicker v-model="file" @error="(message) => (error = message)" />
                    <v-checkbox v-model="removeBackground" color="primary" density="compact" hide-details class="rounded-lg border border-gray-200 bg-gray-50 px-2">
                        <template #label>
                            <span class="text-xs leading-relaxed text-gray-700">
                                <strong class="text-gray-900">Hapus latar belakang putih otomatis</strong> — disarankan untuk foto/scan tanda tangan di kertas putih agar hasilnya transparan dan rapi di dokumen PDF.
                            </span>
                        </template>
                    </v-checkbox>
                    <div class="flex items-center justify-between gap-2">
                        <v-btn v-if="file" variant="tonal" color="neutral" size="small" :prepend-icon="mdiClose" @click="file = null">Ganti File</v-btn>
                        <v-btn color="primary" variant="flat" class="ml-auto" :prepend-icon="mdiUpload" :loading="busy" @click="save">Upload &amp; Simpan</v-btn>
                    </div>
                </div>

                <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-3 text-xs sm:text-sm">{{ error }}</v-alert>
            </div>
        </div>
    </v-card>
</template>
