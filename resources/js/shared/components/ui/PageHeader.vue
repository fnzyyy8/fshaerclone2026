<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useDropdown } from '@/shared/composables/useDropdown';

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

const { open: menuOpen, root: menuRoot } = useDropdown();

const backClass =
    'mt-0.5 sm:mt-0 w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white border border-gray-200 text-gray-600 hover:text-aergas-navy hover:border-aergas-navy/40 hover:bg-aergas-light-blue/60 inline-flex items-center justify-center shrink-0 shadow-xs transition-colors';
</script>

<template>
    <div class="flex items-start justify-between gap-3 sm:items-center">
        <div class="flex min-w-0 flex-1 items-start gap-2.5 sm:items-center sm:gap-3">
            <template v-if="backUrl">
                <a v-if="backIsExternal" :href="backUrl" :title="backLabel" :aria-label="backLabel" :class="backClass">
                    <i class="fas fa-arrow-left text-sm sm:text-base"></i>
                </a>
                <Link v-else :href="backUrl" :title="backLabel" :aria-label="backLabel" :class="backClass">
                    <i class="fas fa-arrow-left text-sm sm:text-base"></i>
                </Link>
            </template>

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

            <div ref="menuRoot" class="relative md:hidden">
                <button
                    type="button"
                    :aria-expanded="menuOpen"
                    aria-haspopup="true"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 shadow-xs transition-colors hover:bg-gray-50 sm:text-sm"
                    @click="menuOpen = !menuOpen"
                >
                    <i class="fas fa-ellipsis-v text-aergas-navy"></i>
                    <span>{{ menuLabel }}</span>
                    <i
                        class="fas fa-chevron-down text-[10px] text-gray-400 transition-transform"
                        :class="{ 'rotate-180': menuOpen }"
                    ></i>
                </button>

                <Transition
                    enter-active-class="transition ease-out duration-150"
                    enter-from-class="opacity-0 scale-95"
                    leave-active-class="transition ease-in duration-100"
                    leave-to-class="opacity-0 scale-95"
                >
                    <div
                        v-if="menuOpen"
                        role="menu"
                        class="absolute right-0 z-50 mt-2 w-56 max-w-[calc(100vw-2rem)] origin-top-right rounded-xl border border-gray-200 bg-white py-1.5 shadow-xl"
                        @click="menuOpen = false"
                    >
                        <slot name="mobileActions">
                            <slot name="actions" />
                        </slot>
                    </div>
                </Transition>
            </div>
        </div>
    </div>
</template>
