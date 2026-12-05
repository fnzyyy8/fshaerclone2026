<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue';
import { useZoom } from '@/shared/composables/useZoom';

// Full-screen photo viewer with zoom (buttons, mouse wheel, + / - / 0 keys)
// and drag-to-pan. Replaces the #imageModal / #photoModal copies in 13 Blade pages.

const props = withDefaults(
    defineProps<{
        src: string;
        alt?: string;
    }>(),
    { alt: '' },
);

const open = defineModel<boolean>('open', { required: true });

const zoom = useZoom();

function close(): void {
    open.value = false;
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') close();
    else if (event.key === '+' || event.key === '=') zoom.zoomIn();
    else if (event.key === '-') zoom.zoomOut();
    else if (event.key === '0') zoom.reset();
}

watch(
    open,
    (isOpen) => {
        zoom.reset();
        document.body.style.overflow = isOpen ? 'hidden' : '';
        if (isOpen) {
            window.addEventListener('keydown', onKeydown);
        } else {
            window.removeEventListener('keydown', onKeydown);
        }
    },
    { immediate: true },
);

// A new photo starts unzoomed.
watch(() => props.src, zoom.reset);

onBeforeUnmount(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', onKeydown);
});

const controlClass =
    'flex h-10 w-10 items-center justify-center rounded-full bg-white/15 text-white transition-colors hover:bg-white/30';
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-9999 overflow-hidden bg-black/90"
            role="dialog"
            aria-modal="true"
            :aria-label="alt || 'Foto'"
            @click.self="close"
            @wheel.prevent="zoom.onWheel"
        >
            <div class="absolute top-5 right-5 z-10 flex gap-2.5">
                <button type="button" :class="controlClass" title="Zoom In (+)" @click="zoom.zoomIn">
                    <i class="fas fa-search-plus"></i>
                </button>
                <button type="button" :class="controlClass" title="Zoom Out (-)" @click="zoom.zoomOut">
                    <i class="fas fa-search-minus"></i>
                </button>
                <button type="button" :class="controlClass" title="Reset (0)" @click="zoom.reset">
                    <i class="fas fa-compress"></i>
                </button>
                <button type="button" :class="controlClass" title="Tutup (Esc)" @click="close">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <img
                :src="src"
                :alt="alt"
                referrerpolicy="no-referrer"
                draggable="false"
                class="absolute top-1/2 left-1/2 select-none"
                :class="[
                    zoom.isZoomed.value ? 'max-h-none max-w-none' : 'max-h-[90%] max-w-[90%]',
                    zoom.dragging.value ? 'cursor-grabbing' : zoom.isZoomed.value ? 'cursor-grab' : 'cursor-zoom-in',
                    { 'transition-transform duration-200 ease-out': !zoom.dragging.value },
                ]"
                :style="{ transform: zoom.transform.value }"
                @click="!zoom.isZoomed.value && zoom.zoomIn()"
                @pointerdown="zoom.onPointerDown"
                @pointermove="zoom.onPointerMove"
                @pointerup="zoom.onPointerUp"
                @pointercancel="zoom.onPointerUp"
            />

            <p v-if="alt" class="absolute bottom-5 left-1/2 -translate-x-1/2 rounded-sm bg-black/60 px-3 py-1 text-sm text-white">
                {{ alt }}
            </p>
        </div>
    </Teleport>
</template>
