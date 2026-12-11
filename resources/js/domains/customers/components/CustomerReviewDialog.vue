<script setup lang="ts">
import { mdiCheck, mdiClose } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// Notes dialog for validating (notes optional) or rejecting (reason required) a customer.

const props = defineProps<{ mode: 'validate' | 'reject' | null; processing?: boolean }>();
const emit = defineEmits<{ close: []; submit: [notes: string] }>();

const notes = ref('');
watch(
    () => props.mode,
    () => (notes.value = ''),
);

const open = computed({
    get: () => props.mode !== null,
    set: (value) => value || emit('close'),
});
const isReject = computed(() => props.mode === 'reject');
const canSubmit = computed(() => !props.processing && (!isReject.value || notes.value.trim() !== ''));
</script>

<template>
    <BaseModal v-model:open="open" :title="isReject ? 'Reject Calon Pelanggan' : 'Validasi Calon Pelanggan'">
        <p class="mb-3 text-sm text-gray-600">
            {{ isReject ? 'Calon pelanggan akan ditolak. Aksi ini tidak dapat dibatalkan.' : 'Calon pelanggan akan bisa melanjutkan ke modul SK.' }}
        </p>
        <v-textarea
            v-model="notes"
            :label="isReject ? 'Alasan penolakan (wajib)' : 'Catatan validasi (opsional)'"
            maxlength="500"
            rows="3"
            auto-grow
            autofocus
        />

        <template #footer>
            <v-btn @click="emit('close')" color="neutral" variant="tonal">Batal</v-btn>
            <v-btn
                :color="isReject ? 'error' : 'success'"
                variant="flat"
                :prepend-icon="isReject ? mdiClose : mdiCheck"
                :loading="processing"
                :disabled="!canSubmit"
                @click="emit('submit', notes.trim())"
            >
                {{ isReject ? 'Reject' : 'Validate' }}
            </v-btn>
        </template>
    </BaseModal>
</template>
