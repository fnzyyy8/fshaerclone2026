<script setup lang="ts">
// Spinning circle with an optional label, e.g. while a list is loading.

withDefaults(
    defineProps<{
        label?: string;
        size?: 'sm' | 'md' | 'lg';
    }>(),
    { label: '', size: 'md' },
);

const sizeClass = {
    sm: 'h-5 w-5',
    md: 'h-8 w-8',
    lg: 'h-12 w-12',
} as const;
</script>

<template>
    <div class="flex flex-col items-center justify-center" role="status">
        <div class="animate-spin rounded-full border-b-2 border-aergas-navy" :class="sizeClass[size]"></div>
        <p v-if="label" class="mt-4 text-gray-500">{{ label }}</p>
        <span v-else class="sr-only">Memuat...</span>
    </div>
</template>
