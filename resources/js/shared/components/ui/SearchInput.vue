<script setup lang="ts">
import { mdiMagnify } from '@mdi/js';

// Vuetify text field with a search icon and a clear button. Use with v-model;
// clearing sets the value back to '' (Vuetify would give null).

withDefaults(
    defineProps<{
        placeholder?: string;
    }>(),
    { placeholder: 'Cari...' },
);

const model = defineModel<string>({ required: true });
</script>

<template>
    <v-text-field
        :model-value="model"
        :placeholder="placeholder"
        :prepend-inner-icon="mdiMagnify"
        :aria-label="placeholder"
        enterkeyhint="search"
        variant="outlined"
        density="compact"
        color="primary"
        clearable
        hide-details
        @update:model-value="model = $event ?? ''"
    />
</template>
