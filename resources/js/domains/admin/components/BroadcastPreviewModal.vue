<script setup lang="ts">
import { mdiEye } from '@mdi/js';
import type { BroadcastPreviewItem } from '@/domains/admin/types/broadcast';
import BroadcastPanel from '@/shared/components/broadcast/BroadcastPanel.vue';

// The same card users get, shown only to the super admin; nothing is saved or recorded.
// v-dialog closes on Escape and on a click outside.

const item = defineModel<BroadcastPreviewItem | null>({ required: true });
</script>

<template>
    <v-dialog :model-value="!!item" max-width="512" aria-label="Preview broadcast" @update:model-value="(open) => !open && (item = null)">
        <BroadcastPanel v-if="item" :item="item" data-broadcast-preview>
            <span class="mr-auto inline-flex items-center gap-1 text-xs text-gray-500"><v-icon :icon="mdiEye" size="14" />Preview, hanya tampil di Anda</span>
            <v-btn color="secondary" variant="flat" @click="item = null">Tutup</v-btn>
        </BroadcastPanel>
    </v-dialog>
</template>
