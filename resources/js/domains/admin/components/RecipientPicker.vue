<script setup lang="ts">
import { mdiMagnify } from '@mdi/js';
import { computed, ref } from 'vue';
import type { BroadcastUserOption } from '@/domains/admin/types/broadcast';

// Searchable checkbox list of accounts. The selection is the model, so accounts
// hidden by the search stay selected.

const props = defineProps<{ users: BroadcastUserOption[] }>();
const selected = defineModel<number[]>({ required: true });
const search = ref('');

const filtered = computed(() => {
    const term = search.value.trim().toLowerCase();
    return term ? props.users.filter((u) => u.name.toLowerCase().includes(term) || (u.username ?? '').toLowerCase().includes(term)) : props.users;
});
</script>

<template>
    <div class="rounded-lg border border-gray-200">
        <div class="flex items-center gap-2 border-b border-gray-200 p-2">
            <v-text-field v-model="search" placeholder="Cari nama atau username..." :prepend-inner-icon="mdiMagnify" hide-details clearable class="min-w-0 flex-1" />
            <v-chip size="small" variant="tonal" color="primary">{{ selected.length }} dipilih</v-chip>
        </div>
        <div class="max-h-56 divide-y divide-gray-100 overflow-y-auto">
            <label v-for="user in filtered" :key="user.id" class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm hover:bg-gray-50">
                <v-checkbox-btn v-model="selected" :value="user.id" color="primary" density="compact" class="flex-none" />
                <span class="text-gray-800">{{ user.name }}</span>
                <span class="text-xs text-gray-400">@{{ user.username }}</span>
            </label>
            <p v-if="filtered.length === 0" class="px-3 py-4 text-center text-sm text-gray-500">Tidak ada akun yang cocok.</p>
        </div>
    </div>
</template>
