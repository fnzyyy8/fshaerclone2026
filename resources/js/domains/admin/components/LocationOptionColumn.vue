<script setup lang="ts">
import { ref } from 'vue';
import type { ManagedLocationOption } from '@/domains/admin/types/settings';

// One level of the location tree: add box + chips. Chips of used options show a
// lock with the reason instead of a delete button.

const props = defineProps<{
    title: string;
    parentName?: string;
    options: ManagedLocationOption[];
    selectedId?: number | null;
    /** False when the level above has nothing selected. */
    enabled: boolean;
    placeholder: string;
    emptyText: string;
    adding: boolean;
    /** Kelurahan chips are not selectable (no level below). */
    selectable?: boolean;
}>();

const emit = defineEmits<{ select: [id: number]; add: [name: string, done: (ok: boolean) => void]; delete: [option: ManagedLocationOption] }>();

const name = ref('');

function submit(): void {
    if (!name.value.trim()) return;
    emit('add', name.value, (ok) => ok && (name.value = ''));
}

function lockReason(option: ManagedLocationOption): string {
    if (option.usage_count > 0) return `Tidak bisa dihapus: sudah digunakan pada ${option.usage_count} data/dokumen pelanggan`;
    if (option.children_count > 0) return `Tidak bisa dihapus: masih memiliki ${option.children_count} sub-wilayah di bawahnya`;
    return 'Tidak bisa dihapus: sedang digunakan sebagai wilayah default';
}

function chipClass(option: ManagedLocationOption): string {
    if (props.selectable && props.selectedId === option.id) return 'border-aergas-navy bg-aergas-navy text-white';
    const hover = props.selectable ? ' hover:border-aergas-orange' : '';
    return (option.can_delete ? 'border-gray-200 bg-white text-gray-800' : 'border-orange-200 bg-orange-50 text-orange-900') + hover;
}
</script>

<template>
    <div class="rounded-lg border border-gray-200 bg-gray-50/50 p-4">
        <div class="mb-3 flex items-center justify-between">
            <span class="text-sm font-semibold text-gray-800">
                {{ title }} <span v-if="parentName" class="text-xs font-normal text-aergas-orange">({{ parentName }})</span>
            </span>
            <span class="text-xs text-gray-500">{{ options.length }} opsi</span>
        </div>

        <form class="mb-3 flex gap-2" @submit.prevent="submit">
            <input
                v-model="name"
                type="text"
                maxlength="120"
                :disabled="!enabled"
                :placeholder="placeholder"
                class="flex-1 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm focus:border-transparent focus:ring-2 focus:ring-aergas-orange disabled:bg-gray-100"
            />
            <button type="submit" :disabled="!enabled || adding || !name.trim()" class="rounded-lg bg-aergas-navy px-3 py-1.5 text-sm font-medium text-white hover:bg-aergas-orange disabled:opacity-50">
                <i class="fas fa-plus"></i>
            </button>
        </form>

        <div class="flex max-h-40 flex-wrap gap-1.5 overflow-y-auto">
            <span
                v-for="option in options"
                :key="option.id"
                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-colors"
                :class="[chipClass(option), selectable ? 'cursor-pointer' : '']"
                @click="selectable && emit('select', option.id)"
            >
                <span>{{ option.name }}</span>
                <span
                    v-if="option.usage_count > 0"
                    class="rounded-full px-1.5 py-0.5 text-[10px]"
                    :class="selectable && selectedId === option.id ? 'bg-white/20 text-white' : 'bg-orange-100 text-orange-700'"
                    :title="`Digunakan pada ${option.usage_count} data/dokumen pelanggan`"
                >
                    {{ option.usage_count }}
                </span>
                <button v-if="option.can_delete" type="button" class="opacity-70 hover:text-red-600 hover:opacity-100" title="Hapus opsi" @click.stop="emit('delete', option)">
                    <i class="fas fa-times"></i>
                </button>
                <span v-else :title="lockReason(option)" class="opacity-80"><i class="fas fa-lock text-[10px]"></i></span>
            </span>
            <span v-if="options.length === 0" class="text-xs text-gray-400 italic">{{ emptyText }}</span>
        </div>
    </div>
</template>
