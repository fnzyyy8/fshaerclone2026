<script setup lang="ts">
// On/off switch with a label on the right.

defineProps<{ label: string }>();

const model = defineModel<boolean>({ default: false });
</script>

<template>
    <label class="inline-flex cursor-pointer items-center">
        <input v-model="model" type="checkbox" class="peer sr-only" />
        <div
            class="peer relative h-6 w-11 rounded-full bg-gray-200 peer-checked:bg-blue-600 after:absolute after:start-[2px] after:top-[2px] after:h-5 after:w-5 after:rounded-full after:border after:border-gray-300 after:bg-white after:transition-all after:content-[''] peer-checked:after:translate-x-full peer-checked:after:border-white"
        ></div>
        <span class="ms-3 text-sm font-semibold text-gray-700 peer-checked:text-blue-600">{{ label }}</span>
    </label>
</template>
