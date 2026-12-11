<script setup lang="ts">
import { mdiAlert, mdiHelp } from '@mdi/js';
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
            <v-avatar size="64" :color="isDanger ? 'error' : 'primary'" variant="tonal" class="mb-4">
                <v-icon :icon="isDanger ? mdiAlert : mdiHelp" size="30" />
            </v-avatar>
            <h3 class="mb-2 text-xl font-semibold text-gray-900">{{ current.title }}</h3>
            <p class="text-gray-600">{{ current.text }}</p>

            <div class="mt-6 flex justify-center gap-3">
                <v-btn variant="tonal" color="neutral" height="42" class="px-6!" @click="answer(false)">
                    {{ current.cancelText }}
                </v-btn>
                <v-btn :color="isDanger ? 'error' : 'primary'" variant="flat" height="42" class="px-6!" @click="answer(true)">
                    {{ current.confirmText }}
                </v-btn>
            </div>
        </div>
    </BaseModal>
</template>
