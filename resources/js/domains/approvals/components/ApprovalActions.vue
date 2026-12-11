<script setup lang="ts">
import { computed, ref } from 'vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import { useToast } from '@/shared/composables/useToast';

// Approve / Reject buttons with their notes dialogs, as on the Tracer and CGP
// evidence pages. Approve notes are optional; a reject reason is required
// (min. 10 characters). The parent sends the request:
//   <ApprovalActions :processing="form.processing" @approve="(notes) => ..." @reject="(notes) => ..." />

const props = withDefaults(
    defineProps<{
        /** What is being approved, used in the dialog titles. */
        subject?: string;
        processing?: boolean;
        minRejectLength?: number;
    }>(),
    { subject: 'Photo', processing: false, minRejectLength: 10 },
);

const emit = defineEmits<{
    approve: [notes: string];
    reject: [notes: string];
}>();

const toast = useToast();

const approveOpen = ref(false);
const rejectOpen = ref(false);
const approveNotes = ref('');
const rejectNotes = ref('');

const rejectTooShort = computed(() => rejectNotes.value.trim().length < props.minRejectLength);

function openApprove(): void {
    approveNotes.value = '';
    approveOpen.value = true;
}

function openReject(): void {
    rejectNotes.value = '';
    rejectOpen.value = true;
}

function confirmApprove(): void {
    approveOpen.value = false;
    emit('approve', approveNotes.value.trim());
}

function confirmReject(): void {
    if (rejectTooShort.value) {
        toast.warning(`Alasan reject harus minimal ${props.minRejectLength} karakter`);
        return;
    }
    rejectOpen.value = false;
    emit('reject', rejectNotes.value.trim());
}
</script>

<template>
    <div class="flex gap-2">
        <v-btn :disabled="processing" @click="openApprove" color="success" variant="flat" class="flex-1">
            <i class="fas fa-check mr-1"></i>Approve
        </v-btn>
        <v-btn :disabled="processing" @click="openReject" color="error" variant="flat" class="flex-1">
            <i class="fas fa-times mr-1"></i>Reject
        </v-btn>

        <BaseModal v-model:open="approveOpen">
            <template #header>
                <div class="rounded-t-xl bg-linear-to-r from-green-500 to-green-600 px-6 py-4 text-white">
                    <h3 class="text-xl font-bold">Approve {{ subject }}</h3>
                    <p class="text-sm text-green-100">Konfirmasi approval {{ subject.toLowerCase() }} ini</p>
                </div>
            </template>

            <v-textarea v-model="approveNotes" label="Notes (Optional)" placeholder="Tambahkan catatan (opsional)..." rows="3" auto-grow autofocus />

            <div class="mt-4 flex gap-3">
                <v-btn @click="approveOpen = false" color="neutral" variant="tonal" class="flex-1">
                    Batal
                </v-btn>
                <v-btn @click="confirmApprove" color="success" variant="flat" class="flex-1">
                    ✓ Approve
                </v-btn>
            </div>
        </BaseModal>

        <BaseModal v-model:open="rejectOpen">
            <template #header>
                <div class="rounded-t-xl bg-linear-to-r from-red-500 to-red-600 px-6 py-4 text-white">
                    <h3 class="text-xl font-bold">Reject {{ subject }}</h3>
                    <p class="text-sm text-red-100">Berikan alasan reject</p>
                </div>
            </template>

            <v-textarea
                v-model="rejectNotes"
                label="Alasan Reject *"
                :placeholder="`Masukkan alasan reject (minimal ${minRejectLength} karakter)...`"
                rows="3"
                auto-grow
                autofocus
                :error="!!rejectNotes && rejectTooShort"
                :messages="`Minimal ${minRejectLength} karakter (${rejectNotes.trim().length})`"
            />

            <div class="mt-4 flex gap-3">
                <v-btn @click="rejectOpen = false" color="neutral" variant="tonal" class="flex-1">
                    Batal
                </v-btn>
                <v-btn @click="confirmReject" color="error" variant="flat" class="flex-1">
                    ✗ Reject
                </v-btn>
            </div>
        </BaseModal>
    </div>
</template>
