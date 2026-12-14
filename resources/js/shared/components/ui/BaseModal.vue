<script setup lang="ts">
import { mdiClose } from '@mdi/js';
import { ref } from 'vue';

// Dialog used by every modal (confirm, approve/reject, forms), built on v-dialog.
// Open/close with v-model:open. Closes on Esc and on a click outside unless
// `dismissible` is false. Once open, focus moves to the first element marked
// `autofocus` inside it.

const props = withDefaults(
    defineProps<{
        title?: string;
        size?: 'sm' | 'md' | 'lg' | 'xl';
        /** Set false for dialogs that must be answered with a button. */
        dismissible?: boolean;
        /**
         * Tall document viewer: full screen on mobile, 90% height on desktop (set on the dialog,
         * so it holds while the content is still loading), body without padding.
         */
        fullHeight?: boolean;
    }>(),
    { title: '', size: 'md', dismissible: true, fullHeight: false },
);

const open = defineModel<boolean>('open', { required: true });

const card = ref<{ $el: HTMLElement } | null>(null);

const maxWidth = { sm: 384, md: 448, lg: 672, xl: 896 } as const;

function close(): void {
    if (props.dismissible) open.value = false;
}

function focusFirst(): void {
    card.value?.$el.querySelector<HTMLElement>('[autofocus]')?.focus();
}
</script>

<template>
    <v-dialog
        :model-value="open"
        :max-width="maxWidth[size]"
        :persistent="!dismissible"
        :fullscreen="fullHeight && $vuetify.display.xs"
        :height="fullHeight && !$vuetify.display.xs ? '90dvh' : undefined"
        scrollable
        @update:model-value="(value) => !value && close()"
        @after-enter="focusFirst"
    >
        <v-card
            ref="card"
            :aria-label="title || undefined"
            :rounded="fullHeight && $vuetify.display.xs ? 0 : 'xl'"
            :class="fullHeight ? 'flex h-full flex-col' : undefined"
        >
            <slot name="header">
                <template v-if="title">
                    <div class="flex items-center justify-between gap-3 px-6 py-4">
                        <h3 class="text-lg font-semibold text-gray-900">{{ title }}</h3>
                        <v-btn v-if="dismissible" :icon="mdiClose" variant="text" size="small" color="neutral" aria-label="Tutup" @click="close" />
                    </div>
                    <v-divider class="border-gray-200" opacity="1" />
                </template>
            </slot>

            <div :class="fullHeight ? 'flex min-h-0 flex-1 flex-col' : 'overflow-y-auto p-6'">
                <slot />
            </div>

            <template v-if="$slots.footer">
                <v-divider class="border-gray-200" opacity="1" />
                <div class="flex shrink-0 justify-end gap-3" :class="fullHeight ? 'bg-gray-50 px-4 py-3 sm:px-5' : 'px-6 py-4'">
                    <slot name="footer" />
                </div>
            </template>
        </v-card>
    </v-dialog>
</template>
