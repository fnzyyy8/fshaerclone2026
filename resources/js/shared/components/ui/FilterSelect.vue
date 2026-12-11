<script setup lang="ts">
// Vuetify select for a list filter. "" means "no filter": the field is then empty and
// shows `allLabel` (e.g. "Semua Status") as its placeholder. The clear (x) button
// sets the value back to "".

export interface FilterOption {
    value: string | number;
    label: string;
}

withDefaults(
    defineProps<{
        options: FilterOption[];
        /** Placeholder while no option is chosen, e.g. "Semua Status". */
        allLabel?: string;
        ariaLabel?: string;
    }>(),
    { allLabel: 'Semua', ariaLabel: undefined },
);

const model = defineModel<string | number>({ required: true });
</script>

<template>
    <v-select
        :model-value="model === '' ? null : model"
        :items="options"
        item-title="label"
        item-value="value"
        :placeholder="allLabel"
        :aria-label="ariaLabel ?? allLabel"
        variant="outlined"
        density="compact"
        color="primary"
        clearable
        hide-details
        @update:model-value="model = $event ?? ''"
    />
</template>
