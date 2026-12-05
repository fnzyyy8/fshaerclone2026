<script setup lang="ts">
import { useGeoCamera } from '@/shared/composables/useGeoCamera';

// "Ambil Foto (Kamera + Lokasi)" button: opens the camera, burns in the GPS /
// time / worker watermark, and emits the resulting JPEG.
// Vue version of components/geo-camera-button.blade.php.

const props = withDefaults(
    defineProps<{
        /** Slot label, written into the watermark. */
        title: string;
        /** File name prefix, usually the slot field name. */
        fileBase: string;
        disabled?: boolean;
    }>(),
    { disabled: false },
);

const emit = defineEmits<{
    captured: [file: File];
}>();

const { busy, capture } = useGeoCamera();

async function open(): Promise<void> {
    const file = await capture(props.title, props.fileBase);
    if (file) {
        emit('captured', file);
    }
}
</script>

<template>
    <button
        type="button"
        :disabled="disabled || busy"
        class="inline-flex items-center gap-2 rounded-lg bg-purple-600 px-3 py-1.5 text-xs font-medium text-white transition-colors hover:bg-purple-700 disabled:cursor-not-allowed disabled:opacity-50"
        @click.stop="open"
    >
        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-camera'"></i>
        <span>Ambil Foto (Kamera + Lokasi)</span>
    </button>
</template>
