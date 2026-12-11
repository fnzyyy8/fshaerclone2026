<script setup lang="ts">
// Vuetify card with an optional icon + title + description header and an
// "actions" slot on the right of the header. Header and content sit in one inner
// <div> that carries the padding (`inset`, default p-6), so the title is padded
// too; the padding is not on the VCard because Vuetify's own `padding: 0` wins.

withDefaults(
    defineProps<{ title?: string; icon?: string; description?: string; padding?: boolean; inset?: string }>(),
    { title: undefined, icon: undefined, description: undefined, padding: true, inset: 'p-6' },
);
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="shadow-xs">
        <div :class="padding ? inset : undefined">
            <div v-if="title || $slots.actions" class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 v-if="title" class="flex items-center gap-2 text-lg font-semibold text-gray-900">
                        <i v-if="icon" class="fas text-aergas-orange" :class="`fa-${icon}`"></i>
                        <span>{{ title }}</span>
                    </h2>
                    <p v-if="description" class="mt-0.5 text-xs text-gray-500">{{ description }}</p>
                </div>
                <slot name="actions" />
            </div>
            <slot />
        </div>
    </v-card>
</template>
