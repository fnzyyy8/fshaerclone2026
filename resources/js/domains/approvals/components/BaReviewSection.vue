<script setup lang="ts">
import { mdiFilePdfBox, mdiLock } from '@mdi/js';
import { computed } from 'vue';
import type { BaReviewItem, Reviewer } from '@/domains/approvals/types/photo-review';
import { pdfTabUrl } from '@/shared/utils/pdf-tab';

// Generated Berita Acara of one module on the review page (was components/ba-review-section):
// signature state, tracer / CGP decisions, PDF preview, and approve / reject (/ revert for CGP).

const props = defineProps<{ module: string; items: BaReviewItem[]; reviewer: Reviewer }>();

const emit = defineEmits<{
    review: [ba: BaReviewItem, action: 'approve' | 'reject'];
    revert: [ba: BaReviewItem];
}>();

const TRACER_OPEN = ['tracer_pending', 'tracer_rejected', 'cgp_rejected'];

const generated = computed(() => props.items.filter((ba) => ba.is_generated));
const pendingCount = computed(
    () => generated.value.filter((ba) => (props.reviewer === 'tracer' ? TRACER_OPEN.includes(ba.review_status) : ba.review_status === 'cgp_pending')).length,
);

const badgeColor: Record<string, string> = {
    cgp_approved: 'success',
    cgp_pending: 'info',
    tracer_pending: 'warning',
    tracer_rejected: 'error',
    cgp_rejected: 'error',
};

function isGenerated(ba: BaReviewItem): boolean {
    return ba.is_generated && ba.id !== null;
}

function canReview(ba: BaReviewItem): boolean {
    if (!isGenerated(ba)) return false;
    return props.reviewer === 'tracer' ? TRACER_OPEN.includes(ba.review_status) : ba.review_status === 'cgp_pending';
}

function waitingText(ba: BaReviewItem): string | null {
    if (!isGenerated(ba)) return null;
    if (props.reviewer === 'tracer') {
        if (ba.review_status === 'cgp_pending') return 'Menunggu Review CGP';
        if (ba.review_status === 'cgp_approved') return 'Selesai (CGP Approved)';
        return null;
    }
    return ['tracer_pending', 'tracer_rejected'].includes(ba.review_status) ? '⏳ Menunggu Tracer' : null;
}
</script>

<template>
    <div v-if="items.length" class="border-b border-gray-100 bg-slate-50/60 px-6 pt-5 pb-2">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-gray-900"><i class="fas fa-file-signature mr-2 text-indigo-600"></i>Berita Acara (Generated PDF) — {{ module.toUpperCase() }}</h3>
                <p class="text-xs text-gray-500">Setiap BA yang di-generate wajib direview dan disetujui Tracer &amp; CGP.</p>
            </div>
            <template v-if="generated.length">
                <v-chip v-if="pendingCount > 0" color="warning" variant="tonal" size="small">⏳ {{ pendingCount }} BA Menunggu Review {{ reviewer.toUpperCase() }}</v-chip>
                <v-chip v-else color="success" variant="tonal" size="small">✅ Semua BA Generated Telah Direview</v-chip>
            </template>
        </div>

        <div class="mb-3 grid grid-cols-1 gap-4" :class="{ 'md:grid-cols-2': items.length > 1 }">
            <div
                v-for="ba in items"
                :key="ba.ba_type"
                class="flex flex-col justify-between gap-3 rounded-lg border p-4"
                :class="isGenerated(ba) ? 'border-gray-200 bg-white' : 'border-dashed border-gray-300 bg-gray-50/70'"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-gray-900">{{ ba.short_label }}</div>
                        <div class="text-xs text-gray-500">{{ ba.label }}</div>
                    </div>
                    <v-chip :color="badgeColor[ba.review_status] ?? 'neutral'" variant="tonal" size="small" label class="shrink-0">{{ ba.status_label }}</v-chip>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <v-chip :color="ba.customer_signed ? 'success' : 'neutral'" variant="tonal" size="x-small" label>
                        TTD Pelanggan{{ ba.customer_signed_at ? ` (${ba.customer_signed_at})` : '' }}
                    </v-chip>
                    <v-chip v-if="ba.is_officer_signable" :color="ba.officer_signed ? 'success' : 'warning'" variant="tonal" size="x-small" label>
                        {{ ba.officer_function_label ?? 'Petugas' }}: {{ ba.officer_signed ? (ba.officer_signer_name ?? 'Sudah TTD') : 'Belum TTD' }}
                    </v-chip>
                </div>
                <p v-if="reviewer === 'tracer' && canReview(ba) && ba.approve_block_reason" class="text-xs text-amber-700">{{ ba.approve_block_reason }}</p>

                <div v-if="isGenerated(ba)" class="space-y-1.5 text-xs">
                    <div v-if="ba.tracer_approved_at" class="rounded-sm border border-green-100 bg-green-50 p-2 text-green-800">
                        <span class="font-medium">✅ Tracer:</span> {{ ba.tracer_user_name ?? 'Tracer' }} ({{ ba.tracer_approved_at }})
                        <div v-if="ba.tracer_notes" class="mt-0.5">Catatan: {{ ba.tracer_notes }}</div>
                    </div>
                    <div v-else-if="ba.tracer_rejected_at" class="rounded-sm border border-red-200 bg-red-50 p-2 text-red-800">
                        <span class="font-medium">❌ Ditolak Tracer:</span> {{ ba.tracer_user_name ?? 'Tracer' }} ({{ ba.tracer_rejected_at }})
                        <div v-if="ba.tracer_notes" class="mt-0.5">Alasan: {{ ba.tracer_notes }}</div>
                    </div>
                    <div v-if="ba.cgp_approved_at" class="rounded-sm border border-emerald-200 bg-emerald-50 p-2 text-emerald-800">
                        <span class="font-medium">✅ CGP:</span> {{ ba.cgp_user_name ?? 'CGP' }} ({{ ba.cgp_approved_at }})
                        <div v-if="ba.cgp_notes" class="mt-0.5">Catatan: {{ ba.cgp_notes }}</div>
                    </div>
                    <div v-else-if="ba.cgp_rejected_at" class="rounded-sm border border-red-200 bg-red-50 p-2 text-red-800">
                        <span class="font-medium">❌ Ditolak CGP:</span> {{ ba.cgp_user_name ?? 'CGP' }} ({{ ba.cgp_rejected_at }})
                        <div v-if="ba.cgp_notes" class="mt-0.5">Alasan: {{ ba.cgp_notes }}</div>
                    </div>
                </div>
                <div v-else class="text-xs text-gray-500 italic">
                    <template v-if="!ba.can_preview_and_sign && ba.blocked_reason"><v-icon :icon="mdiLock" size="14" class="mr-1" />{{ ba.blocked_reason }}</template>
                    <template v-else>Dokumen belum ditandatangani / di-generate. Review akan aktif otomatis setelah BA ditandatangani pelanggan atau di-generate.</template>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-2">
                    <v-btn
                        v-if="isGenerated(ba) || ba.can_preview_and_sign"
                        :href="pdfTabUrl(ba.preview_url)"
                        target="_blank"
                        rel="noopener"
                        size="small"
                        color="indigo"
                        variant="tonal"
                        :prepend-icon="mdiFilePdfBox"
                    >
                        Preview BA (PDF)
                    </v-btn>
                    <v-btn v-else disabled size="small" variant="tonal" :prepend-icon="mdiLock" :title="ba.blocked_reason ?? 'Belum masuk prosesnya atau detail material belum diisi.'">
                        Preview BA (PDF)
                    </v-btn>

                    <div v-if="isGenerated(ba)" class="flex items-center gap-2">
                        <template v-if="canReview(ba)">
                            <!-- Tracer approves or rejects only once the customer and the field officer have signed. -->
                            <v-btn
                                v-if="reviewer === 'tracer' && ba.approve_block_reason"
                                size="small"
                                variant="tonal"
                                disabled
                                :prepend-icon="mdiLock"
                                :title="ba.approve_block_reason"
                            >
                                Approve BA
                            </v-btn>
                            <v-btn v-else size="small" color="success" variant="flat" @click="emit('review', ba, 'approve')">✅ Approve BA</v-btn>
                            <v-btn
                                v-if="reviewer === 'tracer' && ba.approve_block_reason"
                                size="small"
                                variant="tonal"
                                disabled
                                :prepend-icon="mdiLock"
                                :title="ba.approve_block_reason"
                            >
                                Reject BA
                            </v-btn>
                            <v-btn v-else size="small" color="error" variant="flat" @click="emit('review', ba, 'reject')">❌ Reject BA</v-btn>
                        </template>
                        <v-btn v-else-if="reviewer === 'cgp' && ba.review_status === 'cgp_approved'" size="small" color="warning" variant="tonal" @click="emit('revert', ba)">
                            ↩️ Revert
                        </v-btn>
                        <span v-else-if="waitingText(ba)" class="text-xs font-medium text-gray-600">{{ waitingText(ba) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
