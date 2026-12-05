<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';

// Pick or drop a signature image (PNG/JPG/WEBP, max 2MB) with a preview.
// v-model is the chosen File; `error` reports a rejected file.

const props = withDefaults(defineProps<{ maxSizeMb?: number }>(), { maxSizeMb: 2 });
const emit = defineEmits<{ error: [message: string] }>();

const file = defineModel<File | null>({ default: null });

const allowed = ['image/png', 'image/jpeg', 'image/webp'];
const preview = ref<string | null>(null);
const dragging = ref(false);
const input = ref<HTMLInputElement | null>(null);

function pick(candidate: File | undefined): void {
    if (!candidate) return;
    if (!allowed.includes(candidate.type)) return emit('error', 'Format file harus PNG, JPG, JPEG, atau WEBP.');
    if (candidate.size > props.maxSizeMb * 1024 * 1024) return emit('error', `Ukuran file maksimal ${props.maxSizeMb}MB.`);
    file.value = candidate;
}

watch(
    file,
    (value) => {
        if (preview.value) URL.revokeObjectURL(preview.value);
        preview.value = value ? URL.createObjectURL(value) : null;
        if (!value && input.value) input.value.value = '';
    },
    { immediate: true },
);

onBeforeUnmount(() => preview.value && URL.revokeObjectURL(preview.value));

function onDrop(event: DragEvent): void {
    dragging.value = false;
    pick(event.dataTransfer?.files[0]);
}
</script>

<template>
    <label
        class="flex h-44 w-full cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed px-4 text-center transition-colors hover:border-aergas-navy hover:bg-aergas-light-blue/40"
        :class="dragging ? 'border-aergas-navy bg-aergas-light-blue/50' : 'border-gray-300 bg-gray-50/50'"
        @dragover.prevent="dragging = true"
        @dragleave="dragging = false"
        @drop.prevent="onDrop"
    >
        <div v-if="file && preview" class="flex max-h-36 flex-col items-center gap-2">
            <img :src="preview" alt="Preview Upload" class="max-h-28 max-w-full rounded-sm object-contain" />
            <span class="max-w-xs truncate text-xs font-medium text-gray-600">{{ file.name }}</span>
        </div>
        <div v-else class="flex flex-col items-center">
            <i class="fas fa-cloud-upload-alt mb-2 text-3xl text-aergas-navy"></i>
            <p class="text-sm font-medium text-gray-700">Klik untuk pilih file atau seret gambar ke sini</p>
            <p class="mt-1 text-xs text-gray-500">Format PNG, JPG, JPEG, WEBP (Maksimal {{ maxSizeMb }}MB)</p>
        </div>
        <input ref="input" type="file" :accept="allowed.join(',')" class="hidden" @change="pick(($event.target as HTMLInputElement).files?.[0])" />
    </label>
</template>
