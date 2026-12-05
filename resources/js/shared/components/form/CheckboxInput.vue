<script setup lang="ts">
// Checkbox with its label on the right.

defineProps<{ label: string }>();

const model = defineModel<boolean>({ default: false });
</script>

<template>
    <label class="inline-flex cursor-pointer items-center gap-2">
        <input v-model="model" type="checkbox" class="h-4 w-4 rounded-sm text-aergas-orange focus:ring-aergas-orange" />
        <span class="text-sm font-medium text-gray-700">{{ label }}</span>
    </label>
</template>
