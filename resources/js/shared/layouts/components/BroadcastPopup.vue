<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BroadcastPanel from '@/shared/components/broadcast/BroadcastPanel.vue';

// Shows the user's pending broadcasts one by one, oldest first. Closing one
// records the view (POST seenUrl) and shows the next.

const page = usePage();
const queue = computed(() => page.props.broadcasts ?? []);
const closed = ref<number[]>([]);
const pending = computed(() => queue.value.filter((b) => !closed.value.includes(b.id)));
const current = computed(() => pending.value[0] ?? null);
const position = computed(() => queue.value.length - pending.value.length + 1);

function close(): void {
    const item = current.value;
    if (!item) return;
    window.axios.post(item.seenUrl).catch(() => undefined);
    closed.value.push(item.id);
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') close();
}

watch(current, (item) => (item ? window.addEventListener('keydown', onKeydown) : window.removeEventListener('keydown', onKeydown)), { immediate: true });
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
    <Teleport to="body">
        <div v-if="current" class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Pengumuman" data-broadcast-popup>
            <div class="absolute inset-0 bg-gray-900/60" @click="close"></div>
            <BroadcastPanel :item="current" :counter="queue.length > 1 ? `${position} / ${queue.length}` : undefined">
                <button type="button" class="rounded-lg bg-aergas-orange px-5 py-2 text-sm font-medium text-white hover:opacity-90" @click="close">
                    {{ pending.length > 1 ? 'Berikutnya' : 'Tutup' }}
                </button>
            </BroadcastPanel>
        </div>
    </Teleport>
</template>
