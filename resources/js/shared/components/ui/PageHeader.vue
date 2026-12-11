<script setup lang="ts">
import { mdiArrowLeft, mdiChevronDown, mdiDotsVertical } from '@mdi/js';
import { router } from '@inertiajs/vue3';

// Vue version of <x-page-header>: back button, title, subtitle, badges, and
// action buttons that collapse into a menu on mobile.
// Slots: subtitle, badges, actions, mobileActions (defaults to actions).

withDefaults(
    defineProps<{
        title: string;
        subtitle?: string;
        backUrl?: string;
        /** Set true when backUrl points at a Blade page (full page load). */
        backIsExternal?: boolean;
        backLabel?: string;
        menuLabel?: string;
    }>(),
    {
        subtitle: undefined,
        backUrl: undefined,
        backIsExternal: false,
        backLabel: 'Kembali',
        menuLabel: 'Aksi',
    },
);

</script>

<template>
    <div class="flex items-start justify-between gap-3 sm:items-center">
        <div class="flex min-w-0 flex-1 items-start gap-2.5 sm:items-center sm:gap-3">
            <!-- Inertia visit, or a plain link when backUrl is a Blade page. -->
            <v-btn
                v-if="backUrl"
                :href="backIsExternal ? backUrl : undefined"
                :icon="mdiArrowLeft"
                variant="outlined"
                color="neutral"
                rounded="lg"
                size="small"
                :title="backLabel"
                :aria-label="backLabel"
                class="mt-0.5 shrink-0 sm:mt-0"
                @click="!backIsExternal && router.visit(backUrl)"
            />

            <div class="min-w-0 flex-1">
                <h1 class="text-xl leading-tight font-bold wrap-break-word text-gray-900 sm:text-2xl lg:text-3xl">
                    {{ title }}
                </h1>

                <div v-if="$slots.subtitle" class="mt-0.5 text-xs text-gray-600 sm:text-sm">
                    <slot name="subtitle" />
                </div>
                <p v-else-if="subtitle" class="mt-0.5 text-xs text-gray-600 sm:text-sm">{{ subtitle }}</p>

                <div v-if="$slots.badges" class="mt-2 flex flex-wrap items-center gap-2">
                    <slot name="badges" />
                </div>
            </div>
        </div>

        <div v-if="$slots.actions || $slots.mobileActions" class="flex shrink-0 items-center gap-2">
            <div v-if="$slots.actions" class="hidden flex-wrap items-center justify-end gap-2 md:flex">
                <slot name="actions" />
            </div>

            <v-menu location="bottom end" offset="8">
                <template #activator="{ props: activator }">
                    <v-btn v-bind="activator" variant="outlined" color="neutral" size="small" height="36" :prepend-icon="mdiDotsVertical" :append-icon="mdiChevronDown" class="md:hidden!">
                        {{ menuLabel }}
                    </v-btn>
                </template>
                <v-card min-width="224" rounded="lg" class="py-1.5!">
                    <slot name="mobileActions">
                        <slot name="actions" />
                    </slot>
                </v-card>
            </v-menu>
        </div>
    </div>
</template>
