<script setup lang="ts">
// "No data" placeholder, as in the empty rows of the Blade index tables.
// The default slot holds an optional action, e.g. a "Buat SK" button.

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        /** Font Awesome icon name without the "fa-" prefix. */
        icon?: string;
    }>(),
    { title: 'Belum ada data', description: '', icon: 'inbox' },
);
</script>

<template>
    <div class="flex flex-col items-center px-4 py-8 text-center text-gray-500">
        <i class="fas mb-3 text-4xl text-gray-300" :class="`fa-${icon}`"></i>
        <p class="mb-1 text-lg font-medium">{{ title }}</p>
        <p v-if="description" class="text-sm">{{ description }}</p>
        <div v-if="$slots.default" class="mt-3">
            <slot />
        </div>
    </div>
</template>
