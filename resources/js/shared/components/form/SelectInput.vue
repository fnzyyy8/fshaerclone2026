<script setup lang="ts">
import type { FilterOption } from '@/shared/components/ui/FilterSelect.vue';

// Styled <select> with v-model for forms. `placeholder` adds an empty first option.

withDefaults(
    defineProps<{ options: FilterOption[]; placeholder?: string; invalid?: boolean }>(),
    { placeholder: undefined, invalid: false },
);

const model = defineModel<string | number | null>();
</script>

<template>
    <select
        v-model="model"
        class="w-full rounded-lg border bg-white px-3.5 py-2 text-sm focus:border-transparent focus:ring-2 focus:ring-aergas-orange"
        :class="invalid ? 'border-red-400' : 'border-gray-300'"
    >
        <option v-if="placeholder !== undefined" value="">{{ placeholder }}</option>
        <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
    </select>
</template>
