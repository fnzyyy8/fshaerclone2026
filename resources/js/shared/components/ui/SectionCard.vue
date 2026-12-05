<script setup lang="ts">
// White card with an optional icon + title + description header and an
// "actions" slot on the right of the header.

withDefaults(
    defineProps<{ title?: string; icon?: string; description?: string; padding?: boolean }>(),
    { title: undefined, icon: undefined, description: undefined, padding: true },
);
</script>

<template>
    <section class="rounded-xl border border-gray-200 bg-white shadow-xs" :class="{ 'p-6': padding }">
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
    </section>
</template>
