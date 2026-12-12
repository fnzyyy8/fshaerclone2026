<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// Notes / reason dialog of the photo review page (approve, reject, approve all, revert).
// `minLength` 0 makes the text optional; otherwise it is required with that many characters.
// The parent sends the request in `submit` and closes the dialog when it succeeds.

export interface NotesRequest {
    title: string;
    label: string;
    confirmText: string;
    color: 'success' | 'error' | 'warning';
    minLength: number;
    initial?: string;
    /** Extra text above the field (what the action does). */
    hint?: string;
    submit: (notes: string) => Promise<boolean>;
}

const props = defineProps<{ request: NotesRequest | null }>();

const open = defineModel<boolean>('open', { required: true });

const notes = ref('');
const sending = ref(false);

watch(
    () => props.request,
    (request) => {
        notes.value = request?.initial ?? '';
    },
);

const length = computed(() => notes.value.trim().length);
const tooShort = computed(() => !!props.request && length.value < props.request.minLength);

async function confirm(): Promise<void> {
    if (!props.request || tooShort.value || sending.value) return;
    sending.value = true;
    const done = await props.request.submit(notes.value.trim());
    sending.value = false;
    if (done) open.value = false;
}
</script>

<template>
    <BaseModal v-model:open="open" :title="request?.title ?? ''" size="md" :dismissible="!sending">
        <template v-if="request">
            <v-alert v-if="request.hint" type="warning" variant="tonal" density="compact" class="mb-4 text-sm">{{ request.hint }}</v-alert>
            <v-textarea
                v-model="notes"
                :label="request.label"
                rows="3"
                auto-grow
                autofocus
                counter="1000"
                maxlength="1000"
                :error="request.minLength > 0 && notes !== '' && tooShort"
                :messages="request.minLength > 0 ? `Minimal ${request.minLength} karakter` : undefined"
            />
        </template>
        <template #footer>
            <v-btn variant="text" color="neutral" :disabled="sending" @click="open = false">Batal</v-btn>
            <v-btn :color="request?.color" variant="flat" :loading="sending" :disabled="tooShort" @click="confirm">{{ request?.confirmText }}</v-btn>
        </template>
    </BaseModal>
</template>
