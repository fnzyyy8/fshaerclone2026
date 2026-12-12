<script setup lang="ts">
import { mdiAccount, mdiAccountGroup, mdiBriefcaseOutline, mdiClockOutline, mdiDelete, mdiEye, mdiImageOutline } from '@mdi/js';
import { computed } from 'vue';
import type { BroadcastRow } from '@/domains/admin/types/broadcast';

const props = defineProps<{ broadcast: BroadcastRow }>();
defineEmits<{ preview: []; delete: [] }>();

const seenPercent = computed(() => {
    const { seen, target } = props.broadcast.progress;
    return target > 0 ? Math.round((seen / target) * 100) : 0;
});
</script>

<template>
    <div class="flex gap-4 px-5 py-4" :class="{ 'opacity-60': broadcast.expired }" :data-broadcast-row="broadcast.id">
        <button
            type="button"
            class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-200 bg-gray-50"
            title="Tampilkan di saya"
            @click="$emit('preview')"
        >
            <v-img v-if="broadcast.image" :src="broadcast.image" width="64" height="64" cover />
            <v-icon v-else :icon="mdiImageOutline" size="22" class="text-gray-300" />
        </button>

        <div class="min-w-0 flex-1 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="truncate font-medium text-gray-900">{{ broadcast.title || 'Tanpa judul' }}</span>
                <v-chip size="x-small" variant="tonal" :color="broadcast.is_once ? 'primary' : '#9333ea'">
                    {{ broadcast.is_once ? 'Sekali per akun' : 'Setiap login' }}
                </v-chip>
                <v-chip v-if="broadcast.expired" size="x-small" variant="tonal" color="neutral">Berakhir, menunggu dibersihkan</v-chip>
            </div>
            <p v-if="broadcast.message" class="line-clamp-2 text-sm whitespace-pre-line text-gray-600">{{ broadcast.message }}</p>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                <span class="inline-flex items-center gap-1"><v-icon :icon="mdiAccountGroup" size="14" />{{ broadcast.audience_label }}</span>
                <span v-if="broadcast.projects.length" class="inline-flex items-center gap-1">
                    <v-icon :icon="mdiBriefcaseOutline" size="14" />{{ broadcast.projects.join(', ') }}
                </span>
                <span class="inline-flex items-center gap-1"><v-icon :icon="mdiClockOutline" size="14" />Berakhir {{ broadcast.expires_at }} WIB</span>
                <span class="inline-flex items-center gap-1"><v-icon :icon="mdiAccount" size="14" />{{ broadcast.creator }}</span>
            </div>

            <div class="flex max-w-xs items-center gap-2 pt-0.5">
                <v-progress-linear :model-value="seenPercent" color="secondary" bg-color="grey-lighten-2" height="6" rounded />
                <span class="shrink-0 text-xs text-gray-500">{{ broadcast.progress.seen }}/{{ broadcast.progress.target }} dilihat</span>
            </div>
        </div>

        <div class="flex shrink-0 flex-col gap-1 sm:flex-row">
            <v-btn :icon="mdiEye" variant="text" size="small" color="neutral" title="Tampilkan di saya" aria-label="Tampilkan di saya" @click="$emit('preview')" />
            <v-btn :icon="mdiDelete" variant="text" size="small" color="error" title="Hapus broadcast" aria-label="Hapus broadcast" @click="$emit('delete')" />
        </div>
    </div>
</template>
