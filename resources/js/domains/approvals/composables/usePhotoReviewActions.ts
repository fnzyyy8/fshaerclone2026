import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { NotesRequest } from '@/domains/approvals/components/ReviewNotesDialog.vue';
import type { BaReviewItem, PhotoReviewInfo, ReviewModule, ReviewPhoto } from '@/domains/approvals/types/photo-review';
import { useToast } from '@/shared/composables/useToast';
import { api } from '@/shared/utils/api';

// Actions of the photo review page. Each one opens the notes dialog (ReviewNotesDialog) with
// the rules the Blade page had, posts to the existing JSON endpoint (the mobile app uses the
// same ones) and reloads the page props.

export function usePhotoReviewActions(review: PhotoReviewInfo, reffId: string) {
    const toast = useToast();

    const notesOpen = ref(false);
    const notesRequest = ref<NotesRequest | null>(null);
    const replaceOpen = ref(false);
    const replacing = ref<ReviewPhoto | null>(null);

    function ask(request: NotesRequest): void {
        notesRequest.value = request;
        notesOpen.value = true;
    }

    /** Posts and reloads; false keeps the dialog open after an error. */
    async function post(url: string | null, data: Record<string, unknown>): Promise<boolean> {
        if (!url) return false;
        const result = await api({ method: 'post', url, data });
        if (!result.success) {
            toast.error(result.message ?? 'Terjadi kesalahan');
            return false;
        }
        toast.success(result.message ?? 'Berhasil disimpan.');
        router.reload();
        return true;
    }

    function photo(action: 'approve' | 'reject' | 'rejectModule' | 'replace' | 'revert', target: ReviewPhoto): void {
        const notes = (text: string) => (text === '' ? null : text);

        if (action === 'approve' || action === 'reject') {
            const approve = action === 'approve';
            ask({
                title: approve ? 'Approve Photo' : 'Reject Photo',
                label: approve ? 'Notes (Optional)' : 'Alasan penolakan (opsional)',
                confirmText: approve ? 'Approve' : 'Reject',
                color: approve ? 'success' : 'error',
                minLength: 0,
                submit: (text) => post(review.urls.approve_photo, { photo_id: target.id, action, notes: notes(text) }),
            });
        } else if (action === 'rejectModule') {
            const module = target.module.toUpperCase();
            ask({
                title: `Reject Module ${module} - Foto Belum Lengkap`,
                label: 'Notes',
                confirmText: 'Reject Module',
                color: 'error',
                minLength: 0,
                initial: `Foto ${target.label} belum diupload. Mohon upload foto wajib terlebih dahulu sebelum submit untuk approval.`,
                submit: (text) => post(review.urls.reject_module, { reff_id: reffId, module: target.module, notes: notes(text) }),
            });
        } else if (action === 'revert') {
            ask({
                title: '⚠️ Batalkan CGP Approval?',
                label: 'Alasan Pembatalan *',
                confirmText: 'Ya, Batalkan',
                color: 'warning',
                minLength: 10,
                hint: 'Status kembali ke CGP Pending, progress customer berkurang, dan customer bisa hilang dari laporan jika module jadi incomplete.',
                submit: (text) => post(review.urls.revert_photo, { photo_id: target.id, reason: text }),
            });
        } else {
            replacing.value = target;
            replaceOpen.value = true;
        }
    }

    function approveAll(module: ReviewModule): void {
        ask({
            title: `Approve All ${module.label} Photos`,
            label: 'Notes (Optional)',
            confirmText: 'Approve All',
            color: 'success',
            minLength: 0,
            submit: (text) => post(review.urls.approve_module, { reff_id: reffId, module: module.key, notes: text === '' ? null : text }),
        });
    }

    function ba(action: 'approve' | 'reject' | 'revert', item: BaReviewItem): void {
        if (action === 'revert') {
            ask({
                title: `Batalkan Approval CGP untuk ${item.short_label}?`,
                label: 'Alasan pembatalan *',
                confirmText: 'Ya, Revert',
                color: 'warning',
                minLength: 5,
                submit: (text) => post(review.urls.revert_ba, { ba_review_id: item.id, reason: text }),
            });
            return;
        }

        const approve = action === 'approve';
        ask({
            title: approve ? `Approve ${item.short_label}?` : `Reject ${item.short_label}?`,
            label: approve ? `Catatan ${review.reviewer === 'cgp' ? 'CGP' : 'approval'} (opsional)` : 'Alasan Penolakan *',
            confirmText: approve ? 'Ya, Approve BA' : 'Ya, Reject BA',
            color: approve ? 'success' : 'error',
            minLength: approve ? 0 : 1,
            submit: (text) => post(review.urls.approve_ba, { ba_review_id: item.id, action, notes: text === '' ? null : text }),
        });
    }

    return { notesOpen, notesRequest, replaceOpen, replacing, photo, approveAll, ba };
}
