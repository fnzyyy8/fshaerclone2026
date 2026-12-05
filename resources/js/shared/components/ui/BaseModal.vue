<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

// Overlay dialog used by every modal (confirm, approve/reject, forms).
// Open/close with v-model:open. Closes on Esc and on a backdrop click.
// On open, focus moves to the first element marked `autofocus` inside it.

const props = withDefaults(
    defineProps<{
        title?: string;
        size?: 'sm' | 'md' | 'lg' | 'xl';
        /** Set false for dialogs that must be answered with a button. */
        dismissible?: boolean;
        /** Tall document viewer: full screen on mobile, 90% height on desktop, body without padding. */
        fullHeight?: boolean;
    }>(),
    { title: '', size: 'md', dismissible: true, fullHeight: false },
);

const open = defineModel<boolean>('open', { required: true });

const panel = ref<HTMLElement | null>(null);

const sizeClass = {
    sm: 'max-w-sm',
    md: 'max-w-md',
    lg: 'max-w-2xl',
    xl: 'max-w-4xl',
} as const;

function close(): void {
    if (props.dismissible) {
        open.value = false;
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        close();
    }
}

// Lock page scroll while open, like the Blade modals (body overflow hidden).
watch(
    open,
    (isOpen) => {
        document.body.style.overflow = isOpen ? 'hidden' : '';
        if (isOpen) {
            window.addEventListener('keydown', onKeydown);
            void nextTick(() => panel.value?.querySelector<HTMLElement>('[autofocus]')?.focus());
        } else {
            window.removeEventListener('keydown', onKeydown);
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-100 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-9999 flex items-center justify-center bg-black/50"
                :class="fullHeight ? 'p-0 sm:p-4' : 'p-4'"
                @click.self="close"
            >
                <div
                    ref="panel"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title || undefined"
                    class="w-full bg-white shadow-2xl"
                    :class="[sizeClass[size], fullHeight ? 'flex h-dvh flex-col overflow-hidden sm:h-[90dvh] sm:rounded-2xl' : 'rounded-xl']"
                >
                    <slot name="header">
                        <div v-if="title" class="flex items-center justify-between border-b border-gray-200 px-6 py-4">
                            <h3 class="text-lg font-semibold text-gray-900">{{ title }}</h3>
                            <button
                                v-if="dismissible"
                                type="button"
                                class="text-gray-400 transition-colors hover:text-gray-600"
                                aria-label="Tutup"
                                @click="close"
                            >
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </slot>

                    <div :class="fullHeight ? 'flex min-h-0 flex-1 flex-col' : 'p-6'">
                        <slot />
                    </div>

                    <div
                        v-if="$slots.footer"
                        class="flex justify-end gap-3 border-t border-gray-200"
                        :class="fullHeight ? 'shrink-0 bg-gray-50 px-4 py-3 sm:px-5' : 'px-6 py-4'"
                    >
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
