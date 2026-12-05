<script setup lang="ts">
// Text box with a search icon and a clear button. Use with v-model.

withDefaults(
    defineProps<{
        placeholder?: string;
    }>(),
    { placeholder: 'Cari...' },
);

const model = defineModel<string>({ required: true });
</script>

<template>
    <div class="relative">
        <i class="fas fa-search pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-gray-400"></i>
        <input
            v-model="model"
            type="text"
            enterkeyhint="search"
            :placeholder="placeholder"
            class="w-full rounded-lg border border-gray-300 py-2 pr-9 pl-9 text-sm focus:border-aergas-navy focus:ring-2 focus:ring-aergas-navy/20 focus:outline-none"
        />
        <button
            v-if="model"
            type="button"
            class="absolute top-1/2 right-3 -translate-y-1/2 text-gray-400 hover:text-gray-600"
            aria-label="Hapus pencarian"
            @click="model = ''"
        >
            <i class="fas fa-times text-sm"></i>
        </button>
    </div>
</template>
