<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import GeoCameraButton from '@/shared/components/photo/GeoCameraButton.vue';
import PhotoViewer from '@/shared/components/photo/PhotoViewer.vue';
import { useToast } from '@/shared/composables/useToast';
import { isCameraSlot } from '@/shared/composables/useGeoCamera';
import { formatFileSize } from '@/shared/utils/format';
import { renderPdfThumbnail } from '@/shared/utils/pdf-thumbnail';

// One photo slot of an upload form: click or drag-drop a file, or take a photo
// with GeoCamera ("Foto ..." slots only). With cameraOnly the slot takes camera photos
// only (no file picker, no drop); without clearable the picked file has no "Hapus" button. Shows an image / PDF thumbnail preview.
// v-model holds the picked File (null when empty). Same rules as the
// photo slots of sk/sr/gas-in create & edit. Also used for non-photo uploads
// (broadcast image, SPK file, Excel imports): other files show an icon, no preview.

const props = withDefaults(
    defineProps<{
        label: string;
        /** Field name, used as the camera file name. */
        field: string;
        /** Accepted MIME types or extensions, e.g. ['image/*', 'application/pdf', '.xlsx']. */
        accept?: string[];
        maxSizeMb?: number;
        disabled?: boolean;
        /** Shown under the drop zone while disabled. */
        disabledMessage?: string;
        /** Extra line under "Accept: ...", e.g. the size limit. */
        hint?: string;
        /** Validation error(s), e.g. form.errors.file. */
        errorMessages?: string | string[];
        /** Smaller drop zone for forms where 250px is too tall. */
        compact?: boolean;
        /** Documentation photo: GeoCamera only, no file picker or drag & drop. */
        cameraOnly?: boolean;
        /** Show "Hapus" on the picked file. */
        clearable?: boolean;
        /** false: the camera takes a plain photo (no GPS / time / worker watermark). */
        stamp?: boolean;
    }>(),
    {
        accept: () => ['image/*'],
        maxSizeMb: 35,
        disabled: false,
        disabledMessage: 'Isi Reference ID terlebih dahulu',
        compact: false,
        cameraOnly: false,
        clearable: true,
        stamp: true,
    },
);

const file = defineModel<File | null>({ required: true });

const toast = useToast();
const input = ref<HTMLInputElement | null>(null);
const dragging = ref(false);
const preview = ref<string | null>(null);
const viewerOpen = ref(false);

const acceptString = computed(() => props.accept.join(','));
const isPdf = computed(() => file.value?.type === 'application/pdf');
const isImage = computed(() => !!file.value?.type.startsWith('image/'));
const errors = computed(() => [props.errorMessages ?? []].flat().filter((m) => !!m));
const showCamera = computed(() => props.cameraOnly || isCameraSlot(props.label));

let objectUrl: string | null = null;

function revokeObjectUrl(): void {
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
        objectUrl = null;
    }
}

// Build the preview whenever the file changes (picked here or set by the parent).
watch(
    file,
    async (current) => {
        revokeObjectUrl();
        preview.value = null;
        if (!current) {
            return;
        }
        if (current.type === 'application/pdf') {
            const thumbnail = await renderPdfThumbnail(current);
            // Ignore a slow render when another file was picked meanwhile.
            if (file.value === current) {
                preview.value = thumbnail;
            }
        } else if (current.type.startsWith('image/')) {
            objectUrl = URL.createObjectURL(current);
            preview.value = objectUrl;
        }
    },
    { immediate: true },
);

onBeforeUnmount(revokeObjectUrl);

function isAccepted(candidate: File): boolean {
    const name = candidate.name.toLowerCase();
    return props.accept.some((type) => {
        if (type.startsWith('.')) {
            return name.endsWith(type.toLowerCase());
        }
        return type.endsWith('/*') ? candidate.type.startsWith(type.slice(0, -1)) : candidate.type === type;
    });
}

function take(candidate: File): void {
    if (props.disabled) {
        return;
    }
    if (!isAccepted(candidate)) {
        toast.warning(`File type tidak didukung. Hanya menerima: ${acceptString.value}`);
        return;
    }
    if (candidate.size > props.maxSizeMb * 1024 * 1024) {
        toast.warning(`File terlalu besar (${formatFileSize(candidate.size)}). Maksimal ${props.maxSizeMb}MB.`);
        return;
    }
    file.value = candidate;
}

function onChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    const picked = target.files?.[0];
    if (picked) {
        take(picked);
    }
    // Reset so picking the same file again still fires `change`.
    target.value = '';
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    if (props.cameraOnly) {
        return;
    }
    const dropped = event.dataTransfer?.files[0];
    if (dropped) {
        take(dropped);
    }
}

function openDialog(): void {
    if (!props.disabled && !props.cameraOnly) {
        input.value?.click();
    }
}

function clear(): void {
    file.value = null;
}

function openPreview(): void {
    if (isPdf.value && file.value) {
        // PDFs open in a new tab, the thumbnail is only page 1.
        const url = URL.createObjectURL(file.value);
        window.open(url, '_blank', 'noopener');
        window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
        return;
    }
    viewerOpen.value = true;
}
</script>

<template>
    <div>
        <div
            class="rounded-lg border-2 border-dashed p-4 transition"
            :class="[
                compact ? 'min-h-[160px]' : 'min-h-[250px]',
                disabled
                    ? 'cursor-not-allowed border-gray-200 bg-gray-50'
                    : dragging
                      ? 'scale-105 border-blue-400 bg-blue-50 shadow-lg'
                      : errors.length
                        ? 'cursor-pointer border-red-300 bg-red-50'
                        : file
                          ? 'border-green-300 bg-green-50'
                          : 'cursor-pointer border-gray-300 bg-gray-50 hover:border-gray-400 hover:bg-gray-100',
            ]"
            @click="openDialog"
            @dragover.prevent="dragging = !disabled && !cameraOnly"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <input v-if="!cameraOnly" ref="input" type="file" class="hidden" :accept="acceptString" :disabled="disabled" @change="onChange" />

            <div class="mb-3">
                <h4 class="font-semibold text-gray-800">{{ label }}</h4>
                <p class="text-xs text-gray-500">{{ cameraOnly ? 'Ambil foto dengan kamera' : `Accept: ${acceptString}` }}</p>
                <p v-if="hint" class="text-xs text-gray-500">{{ hint }}</p>
                <!-- Photo slots: take a photo or upload an image (cameraOnly: the camera only). -->
                <div v-if="showCamera" class="mt-2 flex flex-wrap gap-2">
                    <GeoCameraButton :title="label" :file-base="field" :disabled="disabled" :stamp="stamp" @captured="take" />
                    <v-btn v-if="!cameraOnly" :disabled="disabled" size="small" color="primary" variant="tonal" @click.stop="openDialog">
                        <i class="fas fa-image mr-2"></i>Upload Foto
                    </v-btn>
                </div>
            </div>

            <div v-if="file">
                <div class="relative">
                    <img
                        v-if="preview"
                        :src="preview"
                        :alt="label"
                        class="w-full rounded-sm border object-cover shadow-xs"
                        :class="compact ? 'h-28' : 'h-40'"
                    />
                    <div v-else-if="isPdf || isImage" class="flex items-center justify-center rounded-sm border bg-white text-sm text-gray-500" :class="compact ? 'h-28' : 'h-40'">
                        <i class="fas mr-2" :class="isPdf ? 'fa-file-pdf text-red-600' : 'fa-spinner fa-spin'"></i>
                        {{ isPdf ? 'PDF' : 'Memuat pratinjau...' }}
                    </div>
                    <div v-else class="flex items-center justify-center rounded-sm border bg-white text-sm text-gray-600" :class="compact ? 'h-28' : 'h-40'">
                        <i class="fas fa-file-alt mr-2 text-2xl text-green-600"></i>
                        File siap di-upload
                    </div>

                    <span
                        v-if="isPdf"
                        class="absolute bottom-2 left-2 z-10 rounded-sm bg-red-600 px-2 py-1 text-xs text-white shadow-sm"
                    >
                        <i class="fas fa-file-pdf mr-1"></i>PDF
                    </span>
                    <v-btn v-if="isPdf || isImage" title="Lihat" icon color="primary" variant="flat" size="x-small" class="absolute! top-2 right-2" @click.stop="openPreview"><i class="fas fa-eye"></i></v-btn>
                    <v-btn v-if="clearable" title="Hapus" icon color="error" variant="flat" size="x-small" class="absolute! top-2 left-2" @click.stop="clear"><i class="fas fa-trash"></i></v-btn>
                </div>
                <p class="mt-2 truncate text-xs text-gray-500">{{ file.name }} · {{ formatFileSize(file.size) }}</p>
            </div>

            <div v-else class="flex flex-col items-center justify-center text-center" :class="compact ? 'py-4' : 'py-8'">
                <template v-if="cameraOnly">
                    <i class="fas fa-camera mb-3 text-3xl text-gray-400"></i>
                    <p class="font-medium text-gray-600">Belum ada foto</p>
                    <p class="mt-1 text-xs text-gray-400">Gunakan tombol kamera di atas</p>
                </template>
                <template v-else>
                    <i
                        class="fas fa-cloud-upload-alt mb-3 text-3xl"
                        :class="dragging ? 'animate-bounce text-blue-500' : 'text-gray-400'"
                    ></i>
                    <p class="font-medium" :class="dragging ? 'text-blue-600' : 'text-gray-600'">
                        {{ dragging ? 'Lepaskan file di sini' : 'Klik untuk upload' }}
                    </p>
                    <p class="mt-1 text-xs" :class="dragging ? 'text-blue-400' : 'text-gray-400'">
                        {{ dragging ? 'File siap di-upload' : 'Drag & drop juga didukung' }}
                    </p>
                </template>
                <p v-if="disabled && disabledMessage" class="mt-3 text-xs text-red-500">{{ disabledMessage }}</p>
            </div>

            <PhotoViewer v-if="preview && !isPdf" v-model:open="viewerOpen" :src="preview" :alt="label" />
        </div>
        <p v-for="message in errors" :key="message" class="mt-1 px-1 text-xs text-red-600">{{ message }}</p>
    </div>
</template>
