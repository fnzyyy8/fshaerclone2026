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
    <v-btn :disabled="disabled" :loading="busy" size="small" color="#9333ea" variant="flat" @click.stop="open">
        <i class="fas fa-camera mr-2"></i>Ambil Foto (Kamera + Lokasi)
    </v-btn>
</template>
