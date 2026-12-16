<script setup lang="ts">
import { mdiCameraOff, mdiChevronDown, mdiFilePdfBox, mdiOpenInNew } from '@mdi/js';
import { computed, ref } from 'vue';
import type { ModulePhotoSlot } from '@/domains/modules/types/record';
import PhotoViewer from '@/shared/components/photo/PhotoViewer.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';
import { photoUrls } from '@/shared/utils/photo-url';
import { pdfTabUrl } from '@/shared/utils/pdf-tab';

// One photo slot of a record: the photo (zoom viewer) or PDF, or a placeholder when it is
// not uploaded yet, with the reviewer's rejection in an expandable panel.

const props = defineProps<{ photo: ModulePhotoSlot }>();

const urls = computed(() => (props.photo.url ? photoUrls(props.photo.url, props.photo.thumb_url) : null));
const viewerOpen = ref(false);
const failed = ref(false);
const showRejection = ref(false);
</script>

<template>
    <v-card variant="outlined" rounded="lg" class="flex flex-col border-gray-200!">
        <div class="flex items-start justify-between gap-2 p-3">
            <div class="min-w-0">
                <div class="truncate text-sm font-medium text-gray-900" :title="photo.label">{{ photo.label }}</div>
                <div class="text-xs text-gray-500">{{ photo.uploaded_at ?? '-' }}</div>
            </div>
            <v-chip :color="photo.required ? '#dc2626' : '#4b5563'" variant="tonal" size="x-small" label>{{ photo.required ? 'Wajib' : 'Opsional' }}</v-chip>
        </div>

        <div class="relative h-44 bg-gray-50">
            <template v-if="urls && !failed">
                <a v-if="urls.isPdf" :href="pdfTabUrl(urls.full)" target="_blank" rel="noopener" class="flex h-full flex-col items-center justify-center gap-1 text-red-600">
                    <v-icon :icon="mdiFilePdfBox" size="48" />
                    <span class="text-xs">Buka PDF</span>
                </a>
                <img v-else :src="urls.thumb" :alt="photo.label" loading="lazy" class="h-full w-full cursor-zoom-in object-cover" @click="viewerOpen = true" @error="failed = true" />
            </template>
            <div v-else-if="urls" class="flex h-full flex-col items-center justify-center gap-2 text-sm text-gray-500">
                Foto tidak dapat dimuat
                <v-btn :href="urls.isPdf ? pdfTabUrl(urls.full) : urls.full" target="_blank" rel="noopener" :append-icon="mdiOpenInNew" size="x-small" variant="tonal">Buka di tab baru</v-btn>
            </div>
            <div v-else class="flex h-full flex-col items-center justify-center gap-1 text-gray-400">
                <v-icon :icon="mdiCameraOff" size="36" />
                <span class="text-xs">Belum diupload</span>
            </div>
            <div v-if="photo.status" class="absolute bottom-2 left-2"><StatusBadge :status="photo.status" /></div>
        </div>

        <div v-if="photo.rejection" class="p-2">
            <v-btn
                block
                size="small"
                variant="tonal"
                :color="photo.rejection.by === 'tracer' ? 'error' : 'warning'"
                :append-icon="mdiChevronDown"
                @click="showRejection = !showRejection"
            >
                Ditolak {{ photo.rejection.by === 'tracer' ? 'Tracer' : 'CGP' }}
            </v-btn>
            <v-expand-transition>
                <v-alert v-show="showRejection" :type="photo.rejection.by === 'tracer' ? 'error' : 'warning'" variant="tonal" density="compact" class="mt-2 text-xs">
                    <div>{{ photo.rejection.at }}<template v-if="photo.rejection.user"> · {{ photo.rejection.user }}</template></div>
                    <div v-if="photo.rejection.notes" class="mt-1 font-medium">{{ photo.rejection.notes }}</div>
                </v-alert>
            </v-expand-transition>
        </div>

        <PhotoViewer v-if="urls && !urls.isPdf" v-model:open="viewerOpen" :src="urls.full" :alt="photo.label" />
    </v-card>
</template>
