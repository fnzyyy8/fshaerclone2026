<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
</script>

<template>
    <!-- Escape and a click outside close the current broadcast too (v-dialog), like the button. -->
    <v-dialog :model-value="!!current" max-width="512" aria-label="Pengumuman" @update:model-value="(open) => !open && close()">
        <BroadcastPanel v-if="current" :item="current" :counter="queue.length > 1 ? `${position} / ${queue.length}` : undefined" data-broadcast-popup>
            <v-btn color="secondary" variant="flat" @click="close">
                {{ pending.length > 1 ? 'Berikutnya' : 'Tutup' }}
            </v-btn>
        </BroadcastPanel>
    </v-dialog>
</template>
