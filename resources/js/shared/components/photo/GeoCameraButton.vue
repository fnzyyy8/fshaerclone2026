<script setup lang="ts">
import { useGeoCamera } from '@/shared/composables/useGeoCamera';

// "Ambil Foto" button: opens the camera, burns in the GPS /
// time / worker watermark, and emits the resulting JPEG.
// Vue version of components/geo-camera-button.blade.php.

const props = withDefaults(
    defineProps<{
        /** Slot label, written into the watermark. */
        title: string;
        /** File name prefix, usually the slot field name. */
        fileBase: string;
        disabled?: boolean;
        /** false: plain camera photo, no GPS / time / worker watermark. */
        stamp?: boolean;
    }>(),
    { disabled: false, stamp: true },
);

const emit = defineEmits<{
    captured: [file: File];
}>();

const { busy, capture } = useGeoCamera();

async function open(): Promise<void> {
    const file = await capture(props.title, props.fileBase, props.stamp);
    if (file) {
        emit('captured', file);
    }
}
</script>

<template>
    <v-btn :disabled="disabled" :loading="busy" size="small" color="primary" variant="flat" @click.stop="open">
        <i class="fas fa-camera mr-2"></i>{{ stamp ? 'Ambil Foto' : 'Ambil Gambar' }}
    </v-btn>
</template>
