<script setup lang="ts">
// Dropdown filter whose first option ("Semua ...") means "no filter" (value "").
// Styled like the global `select` rule of layouts/app.blade.php, which Inertia
// pages do not load.

export interface FilterOption {
    value: string | number;
    label: string;
}

withDefaults(
    defineProps<{
        options: FilterOption[];
        /** Label of the empty option, e.g. "Semua Status". */
        allLabel?: string;
        ariaLabel?: string;
    }>(),
    { allLabel: 'Semua', ariaLabel: undefined },
);

const model = defineModel<string | number>({ required: true });
</script>

<template>
    <select
        v-model="model"
        :aria-label="ariaLabel ?? allLabel"
        class="w-full cursor-pointer rounded-lg border-[1.5px] border-gray-300 bg-white px-3.5 py-2 text-sm text-gray-800 transition hover:border-gray-400 focus:border-aergas-navy focus:ring-2 focus:ring-aergas-navy/20 focus:outline-none"
    >
        <option value="">{{ allLabel }}</option>
        <option v-for="option in options" :key="option.value" :value="option.value">
            {{ option.label }}
        </option>
    </select>
</template>
