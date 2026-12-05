<script setup lang="ts">
// Styled <input> with v-model. Extra attributes (type, placeholder, list,
// required, ...) pass straight through to the input.

withDefaults(defineProps<{ size?: 'sm' | 'md'; invalid?: boolean }>(), { size: 'md', invalid: false });

const model = defineModel<string | number | null>();
</script>

<template>
    <input
        v-model="model"
        class="w-full rounded-lg border bg-white text-sm focus:border-transparent focus:ring-2 focus:ring-aergas-orange"
        :class="[size === 'sm' ? 'px-3 py-1.5' : 'px-3.5 py-2', invalid ? 'border-red-400' : 'border-gray-300']"
    />
</template>
