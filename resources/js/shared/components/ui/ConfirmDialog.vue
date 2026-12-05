<script setup lang="ts">
import { computed } from 'vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import { useConfirm } from '@/shared/composables/useConfirm';

// Renders the request opened by useConfirm().confirm(). Mounted once in AppLayout.

const { current, answer } = useConfirm();

const open = computed({
    get: () => current.value !== null,
    set: (value) => {
        if (!value) {
            answer(false);
        }
    },
});

const isDanger = computed(() => current.value?.variant === 'danger');
</script>

<template>
    <BaseModal v-model:open="open" size="sm">
        <div v-if="current" class="text-center">
            <div
                class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full"
                :class="isDanger ? 'bg-red-100' : 'bg-primary/10'"
            >
                <i
                    class="fas text-2xl"
                    :class="isDanger ? 'fa-exclamation-triangle text-red-600' : 'fa-question text-primary'"
                ></i>
            </div>
            <h3 class="mb-2 text-xl font-semibold text-gray-900">{{ current.title }}</h3>
            <p class="text-gray-600">{{ current.text }}</p>

            <div class="mt-6 flex justify-center gap-3">
                <button
                    type="button"
                    class="rounded-lg bg-gray-300 px-6 py-2.5 font-medium text-gray-800 transition-colors hover:bg-gray-400"
                    @click="answer(false)"
                >
                    {{ current.cancelText }}
                </button>
                <button
                    type="button"
                    class="rounded-lg px-6 py-2.5 font-medium text-white transition-colors"
                    :class="isDanger ? 'bg-red-600 hover:bg-red-700' : 'bg-primary hover:bg-aergas-navy-dark'"
                    @click="answer(true)"
                >
                    {{ current.confirmText }}
                </button>
            </div>
        </div>
    </BaseModal>
</template>
