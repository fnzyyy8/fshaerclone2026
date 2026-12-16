<script setup lang="ts">
import { mdiCameraOff, mdiCheck, mdiClose, mdiFilePdfBox, mdiOpenInNew, mdiUndo, mdiUpload } from '@mdi/js';
import { ref } from 'vue';
import PhotoDecisionPanel from '@/domains/approvals/components/PhotoDecisionPanel.vue';
import type { Reviewer, ReviewPhoto } from '@/domains/approvals/types/photo-review';
import PhotoViewer from '@/shared/components/photo/PhotoViewer.vue';

// One photo slot on the review page: the photo (zoom viewer) or PDF, or a placeholder when
// it is not uploaded / not ready, its tracer and CGP decisions, and the actions the server
// allows (approve, reject, reject module, replace, revert).

defineProps<{ photo: ReviewPhoto; reviewer: Reviewer }>();

const emit = defineEmits<{
    approve: [];
    reject: [];
    rejectModule: [];
    replace: [];
    revert: [];
}>();

const viewerOpen = ref(false);
const failed = ref(false);
</script>

<template>
    <v-card variant="outlined" rounded="lg" class="flex flex-col" :class="photo.placeholder ? 'border-dashed! border-gray-300! bg-gray-50!' : 'border-gray-200!'">
        <div class="relative h-48 bg-gray-100">
            <div v-if="photo.placeholder" class="flex h-full flex-col items-center justify-center gap-1 text-gray-400">
                <v-icon :icon="mdiCameraOff" size="40" />
                <span class="text-sm font-medium text-gray-600">Photo Not Uploaded</span>
                <span v-if="reviewer === 'tracer'" class="text-xs text-red-600">⚠ Required Photo</span>
                <span v-else class="text-xs text-gray-500">Missing from field submission</span>
            </div>
            <template v-else-if="photo.url && !failed">
                <!-- A PDF cannot be shown in an <img>: its thumbnail when the server made one, else a PDF tile. -->
                <template v-if="photo.is_pdf">
                    <img v-if="photo.thumb_url" :src="photo.thumb_url" :alt="photo.label" loading="lazy" class="h-full w-full cursor-zoom-in object-cover" @click="viewerOpen = true" @error="failed = true" />
                    <a v-else :href="photo.url" target="_blank" rel="noopener" class="flex h-full flex-col items-center justify-center gap-2 text-sm text-gray-600 hover:bg-gray-200">
                        <v-icon :icon="mdiFilePdfBox" color="error" size="48" />
                        Buka PDF
                    </a>
                    <span class="absolute top-2 left-2 rounded-sm bg-red-600 px-2 py-1 text-xs text-white shadow-sm"><i class="fas fa-file-pdf mr-1"></i>PDF</span>
                </template>
                <img v-else :src="photo.thumb_url ?? photo.url" :alt="photo.label" loading="lazy" class="h-full w-full cursor-zoom-in object-cover" @click="viewerOpen = true" @error="failed = true" />
            </template>
            <div v-else-if="photo.url" class="flex h-full flex-col items-center justify-center gap-2 text-sm text-gray-500">
                <v-icon :icon="photo.is_pdf ? mdiFilePdfBox : mdiCameraOff" :color="photo.is_pdf ? 'error' : undefined" size="32" />
                {{ photo.is_pdf ? 'PDF tidak dapat dimuat' : 'Image unavailable' }}
                <v-btn :href="photo.url" target="_blank" rel="noopener" :append-icon="mdiOpenInNew" size="x-small" variant="tonal">Buka di tab baru</v-btn>
            </div>
            <div v-else class="flex h-full items-center justify-center text-xs text-gray-400">No image</div>
        </div>

        <div class="flex flex-1 flex-col gap-3 p-4">
            <div>
                <h4 class="font-medium text-gray-900">{{ photo.label }}</h4>
                <v-chip v-if="photo.placeholder && reviewer === 'cgp' && photo.required" color="error" variant="tonal" size="x-small" label class="mt-1">Required</v-chip>
            </div>

            <!-- Placeholder -->
            <template v-if="photo.placeholder">
                <template v-if="reviewer === 'tracer'">
                    <v-chip color="neutral" variant="tonal" size="small" class="w-full justify-center">📷 Menunggu Upload</v-chip>
                    <div v-if="photo.can_reject_module" class="flex gap-2">
                        <v-btn disabled size="small" variant="flat" class="flex-1" title="Tidak dapat approve foto yang belum diupload">Approve</v-btn>
                        <v-btn size="small" color="error" variant="flat" class="flex-1" title="Reject module karena foto wajib belum diupload" @click="emit('rejectModule')">
                            Reject Module
                        </v-btn>
                    </div>
                </template>
                <v-alert v-else type="warning" variant="tonal" density="compact" class="text-center text-xs">
                    <div class="font-medium">Missing Required Photo</div>
                    <div>This photo was not uploaded by field officer</div>
                </v-alert>
            </template>

            <!-- Uploaded photo -->
            <template v-else>
                <div class="space-y-2">
                    <PhotoDecisionPanel
                        v-if="photo.tracer.approved_at"
                        :text="reviewer === 'tracer' ? '✅ Approved by Tracer' : '✅ Tracer Approved'"
                        color="success"
                        at-label="Approved at"
                        :at="photo.tracer.approved_at"
                        :user="photo.tracer.user"
                        :notes="photo.tracer.notes"
                    />
                    <PhotoDecisionPanel
                        v-if="reviewer === 'cgp' && photo.cgp.approved_at"
                        text="✅ Approved by CGP"
                        color="success"
                        at-label="Approved at"
                        :at="photo.cgp.approved_at"
                        :user="photo.cgp.user"
                        :notes="photo.cgp.notes"
                    >
                        <div v-if="photo.can_revert" class="mt-3 border-t border-current/20 pt-3">
                            <v-btn block size="small" color="warning" variant="flat" :prepend-icon="mdiUndo" @click="emit('revert')">Batalkan Approval</v-btn>
                            <p class="mt-1 text-center text-gray-500 italic">⚠️ Foto akan kembali ke status pending untuk di-review ulang</p>
                        </div>
                    </PhotoDecisionPanel>

                    <v-chip
                        v-if="reviewer === 'tracer' ? !photo.tracer.approved_at && !photo.tracer.rejected_at : !photo.cgp.approved_at && !photo.cgp.rejected_at"
                        color="warning"
                        variant="tonal"
                        size="small"
                        class="w-full justify-center"
                    >
                        {{ reviewer === 'tracer' ? '⏳ Pending Review' : '⏳ Pending CGP Review' }}
                    </v-chip>

                    <PhotoDecisionPanel
                        v-if="photo.tracer.rejected_at"
                        :text="reviewer === 'tracer' ? 'Rejected by Tracer' : 'Tracer Feedback'"
                        :color="reviewer === 'tracer' ? 'error' : 'info'"
                        at-label="Rejected at"
                        :at="photo.tracer.rejected_at"
                        :user="photo.tracer.user"
                        :notes="photo.tracer.notes"
                        notes-label="Reason"
                    />
                    <PhotoDecisionPanel
                        v-if="photo.cgp.rejected_at"
                        text="Rejected by CGP"
                        :color="reviewer === 'tracer' ? 'warning' : 'error'"
                        at-label="Rejected at"
                        :at="photo.cgp.rejected_at"
                        :user="photo.cgp.user"
                        :notes="photo.cgp.notes"
                        notes-label="Reason"
                    />

                    <v-chip v-if="reviewer === 'tracer' && photo.updated_after_rejection" color="info" variant="tonal" size="small" class="w-full justify-center">
                        📱 Photo Updated - Needs Re-review
                    </v-chip>
                </div>

                <div class="mt-auto space-y-2">
                    <v-btn v-if="photo.can_replace" block size="small" color="primary" variant="flat" :prepend-icon="mdiUpload" @click="emit('replace')">Replace Photo</v-btn>
                    <p v-if="photo.waiting_reupload" class="py-2 text-center text-sm text-gray-500">Photo rejected. Please update photo to re-review.</p>
                    <div v-if="photo.can_review" class="flex gap-2">
                        <v-btn size="small" color="success" variant="flat" class="flex-1" :prepend-icon="mdiCheck" @click="emit('approve')">Approve</v-btn>
                        <v-btn size="small" color="error" variant="flat" class="flex-1" :prepend-icon="mdiClose" @click="emit('reject')">Reject</v-btn>
                    </div>
                </div>
            </template>
        </div>

        <PhotoViewer v-if="photo.url" v-model:open="viewerOpen" :src="photo.url" :alt="photo.label" />
    </v-card>
</template>
