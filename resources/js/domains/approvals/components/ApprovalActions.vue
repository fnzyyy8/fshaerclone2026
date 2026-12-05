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
        <button
            type="button"
            :disabled="processing"
            class="flex-1 rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-50"
            @click="openApprove"
        >
            <i class="fas fa-check mr-1"></i>Approve
        </button>
        <button
            type="button"
            :disabled="processing"
            class="flex-1 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50"
            @click="openReject"
        >
            <i class="fas fa-times mr-1"></i>Reject
        </button>

        <BaseModal v-model:open="approveOpen">
            <template #header>
                <div class="rounded-t-xl bg-linear-to-r from-green-500 to-green-600 px-6 py-4 text-white">
                    <h3 class="text-xl font-bold">Approve {{ subject }}</h3>
                    <p class="text-sm text-green-100">Konfirmasi approval {{ subject.toLowerCase() }} ini</p>
                </div>
            </template>

            <label class="mb-2 block text-sm font-medium text-gray-700" for="approval-approve-notes">
                Notes (Optional)
            </label>
            <textarea
                id="approval-approve-notes"
                v-model="approveNotes"
                rows="3"
                autofocus
                class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-transparent focus:ring-2 focus:ring-green-500"
                placeholder="Tambahkan catatan (opsional)..."
            ></textarea>

            <div class="mt-4 flex gap-3">
                <button
                    type="button"
                    class="flex-1 rounded-lg bg-gray-200 px-4 py-2 font-medium text-gray-700 transition hover:bg-gray-300"
                    @click="approveOpen = false"
                >
                    Batal
                </button>
                <button
                    type="button"
                    class="flex-1 rounded-lg bg-green-600 px-4 py-2 font-medium text-white transition hover:bg-green-700"
                    @click="confirmApprove"
                >
                    ✓ Approve
                </button>
            </div>
        </BaseModal>

        <BaseModal v-model:open="rejectOpen">
            <template #header>
                <div class="rounded-t-xl bg-linear-to-r from-red-500 to-red-600 px-6 py-4 text-white">
                    <h3 class="text-xl font-bold">Reject {{ subject }}</h3>
                    <p class="text-sm text-red-100">Berikan alasan reject</p>
                </div>
            </template>

            <label class="mb-2 block text-sm font-medium text-gray-700" for="approval-reject-notes">
                Alasan Reject <span class="text-red-500">*</span>
            </label>
            <textarea
                id="approval-reject-notes"
                v-model="rejectNotes"
                rows="3"
                autofocus
                required
                class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:border-transparent focus:ring-2 focus:ring-red-500"
                :placeholder="`Masukkan alasan reject (minimal ${minRejectLength} karakter)...`"
            ></textarea>
            <p class="mt-1 text-xs" :class="rejectNotes && rejectTooShort ? 'text-red-500' : 'text-gray-500'">
                Minimal {{ minRejectLength }} karakter ({{ rejectNotes.trim().length }})
            </p>

            <div class="mt-4 flex gap-3">
                <button
                    type="button"
                    class="flex-1 rounded-lg bg-gray-200 px-4 py-2 font-medium text-gray-700 transition hover:bg-gray-300"
                    @click="rejectOpen = false"
                >
                    Batal
                </button>
                <button
                    type="button"
                    class="flex-1 rounded-lg bg-red-600 px-4 py-2 font-medium text-white transition hover:bg-red-700"
                    @click="confirmReject"
                >
                    ✗ Reject
                </button>
            </div>
        </BaseModal>
    </div>
</template>
