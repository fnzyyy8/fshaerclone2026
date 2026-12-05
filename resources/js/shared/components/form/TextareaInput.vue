<script setup lang="ts">
// Styled <textarea> with v-model. Extra attributes pass through.

withDefaults(defineProps<{ invalid?: boolean }>(), { invalid: false });

const model = defineModel<string | null>();
</script>

<template>
    <textarea
        v-model="model"
        class="min-h-24 w-full resize-y rounded-lg border bg-white px-3 py-2 text-sm text-gray-900 placeholder-gray-400 focus:border-transparent focus:ring-2 focus:ring-aergas-orange focus:outline-none"
        :class="invalid ? 'border-red-400' : 'border-gray-300'"
    ></textarea>
</template>
