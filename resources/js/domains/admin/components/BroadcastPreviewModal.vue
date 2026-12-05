<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue';
import type { BroadcastPreviewItem } from '@/domains/admin/types/broadcast';
import BroadcastPanel from '@/shared/components/broadcast/BroadcastPanel.vue';

// The same card users get, shown only to the super admin; nothing is saved or recorded.

const item = defineModel<BroadcastPreviewItem | null>({ required: true });

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') item.value = null;
}
watch(item, (value) => (value ? window.addEventListener('keydown', onKeydown) : window.removeEventListener('keydown', onKeydown)));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <div v-if="item" class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Preview broadcast" data-broadcast-preview>
            <div class="absolute inset-0 bg-gray-900/60" @click="item = null"></div>
            <BroadcastPanel :item="item">
                <span class="mr-auto self-center text-xs text-gray-500"><i class="fas fa-eye mr-1"></i>Preview, hanya tampil di Anda</span>
                <button type="button" class="rounded-lg bg-aergas-orange px-5 py-2 text-sm font-medium text-white hover:opacity-90" @click="item = null">Tutup</button>
            </BroadcastPanel>
        </div>
    </Teleport>
</template>
