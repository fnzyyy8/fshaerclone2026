<script setup lang="ts">
import { mdiPaperclip } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import type { ReviewPhoto } from '@/domains/approvals/types/photo-review';
import GeoCameraButton from '@/shared/components/photo/GeoCameraButton.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import { isCameraSlot } from '@/shared/composables/useGeoCamera';
import { useToast } from '@/shared/composables/useToast';
import { api } from '@/shared/utils/api';

// "Replace Photo" of the tracer page (admin / super_admin only): uploads a new file for the
// slot, which resets its approval. The camera is offered for "Foto ..." slots only.

const MAX_BYTES = 5 * 1024 * 1024;

const props = defineProps<{ photo: ReviewPhoto | null; url: string }>();

const emit = defineEmits<{ replaced: [] }>();

const open = defineModel<boolean>('open', { required: true });

const toast = useToast();
const file = ref<File | null>(null);
const notes = ref('');
const sending = ref(false);

const showCamera = computed(() => !!props.photo && isCameraSlot(props.photo.label));

watch(open, (isOpen) => {
    if (isOpen) {
        file.value = null;
        notes.value = '';
    }
});

function pick(event: Event): void {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}

async function submit(): Promise<void> {
    if (!props.photo?.id) return;
    if (!file.value) {
        toast.warning('Silakan pilih file foto terlebih dahulu');
        return;
    }
    if (file.value.size > MAX_BYTES) {
        toast.warning('Ukuran file terlalu besar. Maksimal 5MB');
        return;
    }

    const data = new FormData();
    data.append('photo_id', String(props.photo.id));
    data.append('module_name', props.photo.module);
    data.append('new_photo', file.value);
    data.append('replacement_notes', notes.value.trim());

    sending.value = true;
    const result = await api({ method: 'post', url: props.url, data }, 'Terjadi kesalahan saat mengganti foto');
    sending.value = false;

    if (!result.success) {
        toast.error(result.message ?? 'Gagal mengganti foto');
        return;
    }
    toast.success(result.message ?? 'Foto berhasil diganti.');
    open.value = false;
    emit('replaced');
}
</script>

<template>
    <BaseModal v-model:open="open" title="Replace Photo" size="md" :dismissible="!sending">
        <template v-if="photo">
            <p class="mb-3 text-sm font-medium text-gray-700">{{ photo.label }}</p>
            <v-alert type="warning" variant="tonal" density="compact" class="mb-4 text-sm">
                Mengganti foto akan mereset status approval dan foto harus direview ulang.
            </v-alert>

            <label class="mb-2 block text-sm font-medium text-gray-700">Upload Foto Baru <span class="text-red-500">*</span></label>
            <label class="block cursor-pointer rounded-lg border-2 border-dashed border-gray-300 p-4 text-center hover:border-blue-400">
                <input type="file" accept="image/*,.pdf" class="hidden" @change="pick" />
                <i class="fas fa-cloud-upload-alt mb-2 text-3xl text-gray-400"></i>
                <span class="block text-sm text-gray-600">Klik untuk pilih file</span>
                <span class="block text-xs text-gray-500">JPG, PNG, PDF (Max 5MB)</span>
            </label>
            <GeoCameraButton v-if="showCamera" :title="photo.label" :file-base="photo.field" class="mt-3 w-full" @captured="(captured) => (file = captured)" />
            <div v-if="file" class="mt-2 flex items-center gap-1 text-sm text-gray-600">
                <v-icon :icon="mdiPaperclip" size="16" />{{ file.name }}
            </div>

            <v-textarea v-model="notes" label="Catatan Penggantian" placeholder="Alasan penggantian foto..." rows="3" auto-grow maxlength="1000" class="mt-4" />
        </template>
        <template #footer>
            <v-btn variant="text" color="neutral" :disabled="sending" @click="open = false">Batal</v-btn>
            <v-btn color="primary" variant="flat" :loading="sending" @click="submit">Replace Photo</v-btn>
        </template>
    </BaseModal>
</template>
