<script setup lang="ts">
import type { BroadcastRow } from '@/domains/admin/types/broadcast';

defineProps<{ broadcast: BroadcastRow }>();
defineEmits<{ preview: []; delete: [] }>();
</script>

<template>
    <div class="flex gap-4 border-b border-gray-100 px-5 py-4 last:border-b-0" :data-broadcast-row="broadcast.id">
        <img v-if="broadcast.image" :src="broadcast.image" alt="" class="h-20 w-20 shrink-0 rounded-lg border border-gray-200 object-cover" />
        <div class="min-w-0 flex-1 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-medium text-gray-900">{{ broadcast.title || 'Tanpa judul' }}</span>
                <span class="rounded-full px-2 py-0.5 text-xs" :class="broadcast.is_once ? 'bg-blue-50 text-blue-700' : 'bg-purple-50 text-purple-700'">
                    {{ broadcast.is_once ? 'Sekali per akun' : 'Setiap login' }}
                </span>
                <span v-if="broadcast.expired" class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">Berakhir, menunggu dibersihkan</span>
            </div>
            <p v-if="broadcast.message" class="line-clamp-2 text-sm whitespace-pre-line text-gray-600">{{ broadcast.message }}</p>
            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500">
                <span><i class="fas fa-users mr-1"></i>{{ broadcast.audience_label }}</span>
                <span><i class="fas fa-eye mr-1"></i>Dilihat {{ broadcast.progress.seen }} / {{ broadcast.progress.target }} akun</span>
                <span><i class="fas fa-clock mr-1"></i>Berakhir {{ broadcast.expires_at }} WIB</span>
                <span><i class="fas fa-user mr-1"></i>{{ broadcast.creator }}</span>
            </div>
        </div>
        <div class="flex shrink-0 flex-col gap-1 sm:flex-row">
            <button type="button" title="Tampilkan di saya" aria-label="Tampilkan di saya" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-gray-600 hover:bg-gray-100" @click="$emit('preview')">
                <i class="fas fa-eye"></i>
            </button>
            <button type="button" title="Hapus broadcast" aria-label="Hapus broadcast" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-red-600 hover:bg-red-50" @click="$emit('delete')">
                <i class="fas fa-trash"></i>
            </button>
        </div>
    </div>
</template>
