<script setup lang="ts">
import { computed, ref } from 'vue';
import PhotoViewer from '@/shared/components/photo/PhotoViewer.vue';
import { formatDateTime } from '@/shared/utils/format';
import { photoUrls } from '@/shared/utils/photo-url';
import { statusStyle } from '@/shared/utils/status';

// The already-uploaded photo of a slot, with its approval status and date.
// Vue version of components/existing-photo.blade.php.

export interface StoredPhoto {
    photo_url: string | null;
    photo_status: string | null;
    created_at: string | null;
}

const props = defineProps<{
    photo: StoredPhoto | null;
    label: string;
}>();

const viewerOpen = ref(false);
const thumbFailed = ref(false);

const urls = computed(() => (props.photo?.photo_url ? photoUrls(props.photo.photo_url) : null));
const status = computed(() => statusStyle(props.photo?.photo_status));

// The Drive thumbnail URL sometimes fails; fall back to the stored URL once.
const thumbSrc = computed(() =>
    urls.value && thumbFailed.value ? (props.photo?.photo_url ?? '') : (urls.value?.thumb ?? ''),
);
</script>

<template>
    <div v-if="urls" class="relative">
        <a v-if="urls.isPdf" :href="urls.full" target="_blank" rel="noopener" class="block" title="Buka PDF">
            <img
                v-if="!thumbFailed"
                :src="urls.thumb"
                :alt="label"
                loading="lazy"
                referrerpolicy="no-referrer"
                class="h-32 w-full rounded-sm border bg-gray-50 object-cover"
                @error="thumbFailed = true"
            />
            <div v-else class="flex h-32 items-center justify-center rounded-sm border bg-gray-50 text-sm text-gray-500">
                <i class="fas fa-file-pdf mr-2 text-red-600"></i>PDF tersimpan
            </div>
        </a>
        <img
            v-else
            :src="thumbSrc"
            :alt="label"
            loading="lazy"
            referrerpolicy="no-referrer"
            class="h-32 w-full cursor-zoom-in rounded-sm border object-cover"
            @click="viewerOpen = true"
            @error="thumbFailed = true"
        />

        <span class="absolute top-1 left-1 rounded-sm bg-black/60 px-2 py-0.5 text-[11px] text-white">
            <i class="fas fa-image mr-1"></i>Foto saat ini
        </span>
        <span
            class="absolute bottom-1 left-1 rounded-sm px-2 py-0.5 text-[11px] font-medium shadow-sm"
            :class="status.badgeClass"
        >
            {{ status.label }}
        </span>
        <span
            v-if="photo?.created_at"
            class="absolute right-1 bottom-1 rounded-sm bg-black/60 px-2 py-0.5 text-[11px] text-white"
        >
            {{ formatDateTime(photo.created_at) }}
        </span>

        <PhotoViewer v-if="!urls.isPdf" v-model:open="viewerOpen" :src="urls.full" :alt="label" />
    </div>
    <div v-else class="flex h-32 items-center justify-center rounded-sm border border-dashed bg-gray-50 text-gray-400">
        Tidak ada file
    </div>
</template>
