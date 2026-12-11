<script setup lang="ts">
import { mdiAccount, mdiAccountGroup, mdiClockOutline, mdiDelete, mdiEye } from '@mdi/js';
import type { BroadcastRow } from '@/domains/admin/types/broadcast';

defineProps<{ broadcast: BroadcastRow }>();
defineEmits<{ preview: []; delete: [] }>();
</script>

<template>
    <div class="flex gap-4 px-5 py-4" :data-broadcast-row="broadcast.id">
        <v-img v-if="broadcast.image" :src="broadcast.image" width="80" height="80" cover rounded="lg" class="shrink-0 border border-gray-200" />
        <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-medium text-gray-900">{{ broadcast.title || 'Tanpa judul' }}</span>
                <v-chip size="x-small" variant="tonal" :color="broadcast.is_once ? 'primary' : '#9333ea'">
                    {{ broadcast.is_once ? 'Sekali per akun' : 'Setiap login' }}
                </v-chip>
                <v-chip v-if="broadcast.expired" size="x-small" variant="tonal" color="neutral">Berakhir, menunggu dibersihkan</v-chip>
            </div>
            <p v-if="broadcast.message" class="line-clamp-2 text-sm whitespace-pre-line text-gray-600">{{ broadcast.message }}</p>
            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500">
                <span class="inline-flex items-center gap-1"><v-icon :icon="mdiAccountGroup" size="14" />{{ broadcast.audience_label }}</span>
                <span class="inline-flex items-center gap-1"><v-icon :icon="mdiEye" size="14" />Dilihat {{ broadcast.progress.seen }} / {{ broadcast.progress.target }} akun</span>
                <span class="inline-flex items-center gap-1"><v-icon :icon="mdiClockOutline" size="14" />Berakhir {{ broadcast.expires_at }} WIB</span>
                <span class="inline-flex items-center gap-1"><v-icon :icon="mdiAccount" size="14" />{{ broadcast.creator }}</span>
            </div>
        </div>
        <div class="flex shrink-0 flex-col gap-1 sm:flex-row">
            <v-btn :icon="mdiEye" variant="text" size="small" color="neutral" title="Tampilkan di saya" aria-label="Tampilkan di saya" @click="$emit('preview')" />
            <v-btn :icon="mdiDelete" variant="text" size="small" color="error" title="Hapus broadcast" aria-label="Hapus broadcast" @click="$emit('delete')" />
        </div>
    </div>
</template>
