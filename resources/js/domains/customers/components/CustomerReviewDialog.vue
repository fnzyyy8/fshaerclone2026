<script setup lang="ts">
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
        <label for="customer-review-notes" class="mb-1 block text-sm font-medium text-gray-700">
            {{ isReject ? 'Alasan penolakan (wajib)' : 'Catatan validasi (opsional)' }}
        </label>
        <textarea
            id="customer-review-notes"
            v-model="notes"
            rows="3"
            maxlength="500"
            autofocus
            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-aergas-orange focus:ring-aergas-orange"
        ></textarea>

        <template #footer>
            <button type="button" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-100" @click="emit('close')">Batal</button>
            <button
                type="button"
                :disabled="!canSubmit"
                class="rounded-lg px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                :class="isReject ? 'bg-red-600 hover:bg-red-700' : 'bg-green-600 hover:bg-green-700'"
                @click="emit('submit', notes.trim())"
            >
                <i class="fas mr-1" :class="processing ? 'fa-spinner fa-spin' : isReject ? 'fa-times' : 'fa-check'"></i>{{ isReject ? 'Reject' : 'Validate' }}
            </button>
        </template>
    </BaseModal>
</template>
