<script setup lang="ts">
import { mdiUpload } from '@mdi/js';
import { usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { uploadDraftPhoto } from '@/domains/modules/services/moduleFormApi';
import type { EditPhotoSlot } from '@/domains/modules/types/form';
import { canRemovePhotos, isCameraOnlySlot } from '@/domains/modules/utils/module-form';
import ExistingPhoto from '@/shared/components/photo/ExistingPhoto.vue';
import PhotoUploadField from '@/shared/components/photo/PhotoUploadField.vue';
import { useToast } from '@/shared/composables/useToast';

// One photo slot of an edit page: the current photo, a new file (camera for documentation
// photos, pick or drop for the isometric file) and an Upload button that saves it as a
// draft, replacing the old one. Only a super admin may clear the picked file.

const props = defineProps<{
    photoSlot: EditPhotoSlot;
    /** The record URL, e.g. /sk/12. */
    recordUrl: string;
}>();

const toast = useToast();
const canRemove = canRemovePhotos(usePage().props.auth.user?.roles);
const file = ref<File | null>(null);
const uploading = ref(false);
const status = ref<{ ok: boolean; text: string } | null>(null);

async function upload(): Promise<void> {
    if (!file.value || uploading.value) return;
    uploading.value = true;
    status.value = null;
    const result = await uploadDraftPhoto(props.recordUrl, props.photoSlot.field, file.value);
    uploading.value = false;

    if (result.success) {
        status.value = { ok: true, text: '✓ Upload berhasil tersimpan sebagai draft' };
        toast.success('Upload berhasil tersimpan sebagai draft.');
    } else {
        status.value = { ok: false, text: '✗ Upload gagal' };
        toast.error(result.message || 'Upload gagal');
    }
}
</script>

<template>
    <div class="space-y-3 rounded-lg border p-4">
        <ExistingPhoto v-if="!file" :photo="photoSlot.photo" :label="photoSlot.label" />
        <!-- The slot label also titles the camera watermark. -->
        <PhotoUploadField
            v-model="file"
            :label="photoSlot.label"
            :field="photoSlot.field"
            :accept="photoSlot.accept"
            :camera-only="isCameraOnlySlot(photoSlot)"
            :stamp="!photoSlot.plainCamera"
            :clearable="canRemove"
            compact
        />
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs" :class="status ? (status.ok ? 'text-green-600' : 'text-red-600') : 'text-gray-500'">
                {{ status?.text ?? (file ? 'File siap untuk diupload' : '') }}
            </span>
            <v-btn color="primary" variant="flat" size="small" :prepend-icon="mdiUpload" :disabled="!file" :loading="uploading" @click="upload">Upload</v-btn>
        </div>
    </div>
</template>
