<script setup lang="ts">
import { mdiImageRemove } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// Super admin confirmation for "Batalkan Dokumentasi": deletes every photo of one module
// for good, so a reason is required (saved in the audit log).

const props = defineProps<{ moduleName: string | null; photos: number; processing?: boolean }>();
const emit = defineEmits<{ close: []; submit: [reason: string] }>();

const reason = ref('');
watch(
    () => props.moduleName,
    () => (reason.value = ''),
);

const open = computed({
    get: () => props.moduleName !== null,
    set: (value) => value || emit('close'),
});
const canSubmit = computed(() => !props.processing && reason.value.trim() !== '');
</script>

<template>
    <BaseModal v-model:open="open" :title="`Batalkan Dokumentasi ${moduleName ?? ''}`">
        <div class="mb-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <p class="font-medium">Tindakan ini permanen dan tidak bisa dibatalkan.</p>
            <p class="mt-1">
                {{ photos }} foto dokumentasi {{ moduleName }} akan dihapus dari database dan storage. Tanda tangan Berita Acara dan gambar
                isometrik {{ moduleName }} ikut dihapus, semua approval Tracer/CGP direset, dan status modul kembali ke draft. Setelah itu
                data {{ moduleName }} bisa dihapus oleh super admin.
            </p>
        </div>
        <v-textarea v-model="reason" label="Alasan pembatalan (wajib)" maxlength="500" rows="3" auto-grow autofocus />

        <template #footer>
            <v-btn @click="emit('close')" color="neutral" variant="tonal">Batal</v-btn>
            <v-btn color="error" variant="flat" :prepend-icon="mdiImageRemove" :loading="processing" :disabled="!canSubmit" @click="emit('submit', reason.trim())">
                Ya, Hapus Foto
            </v-btn>
        </template>
    </BaseModal>
</template>
