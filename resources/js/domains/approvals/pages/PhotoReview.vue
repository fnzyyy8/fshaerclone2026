<script setup lang="ts">
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import ReplacePhotoDialog from '@/domains/approvals/components/ReplacePhotoDialog.vue';
import ReviewCustomerCard from '@/domains/approvals/components/ReviewCustomerCard.vue';
import ReviewModuleCard from '@/domains/approvals/components/ReviewModuleCard.vue';
import ReviewNotesDialog from '@/domains/approvals/components/ReviewNotesDialog.vue';
import ReviewProgress from '@/domains/approvals/components/ReviewProgress.vue';
import SlotCompletionCard from '@/domains/approvals/components/SlotCompletionCard.vue';
import { usePhotoReviewActions } from '@/domains/approvals/composables/usePhotoReviewActions';
import type { PhotoReviewCustomer, PhotoReviewInfo, ProgressStep, ReviewModule, SlotCompletion } from '@/domains/approvals/types/photo-review';
import PageHeader from '@/shared/components/ui/PageHeader.vue';

// Photo review of one customer: /approvals/tracer/customers/{reff}/photos (was
// approvals/tracer/photos.blade.php) and /approvals/cgp/customers/{reff}/photos (was
// approvals/cgp/photos.blade.php). PhotoReviewPageService decides, per reviewer, which
// photos, BA and modules can be approved, rejected, reverted or replaced.

const props = defineProps<{
    review: PhotoReviewInfo;
    customer: PhotoReviewCustomer;
    progress: ProgressStep[];
    completion: SlotCompletion[];
    modules: ReviewModule[];
}>();

setLayoutProps({ title: props.review.reviewer === 'cgp' ? 'CGP Photo Review' : 'Tracer - Photo Review' });

const actions = usePhotoReviewActions(props.review, props.customer.reff_id_pelanggan);
const { notesOpen, notesRequest, replaceOpen, replacing } = actions;
</script>

<template>
    <Head :title="review.title" />

    <div class="space-y-6">
        <PageHeader
            :title="review.title"
            :subtitle="[customer.nama_pelanggan, customer.alamat].filter(Boolean).join(' - ')"
            :back-url="review.list_url"
            back-label="Kembali ke List"
        />

        <SlotCompletionCard :modules="completion" />

        <ReviewProgress :title="review.reviewer === 'cgp' ? 'CGP Approval Progress' : 'Progress Sequential'" :steps="progress" />

        <ReviewCustomerCard :customer="customer" />

        <ReviewModuleCard
            v-for="module in modules"
            :key="module.key"
            :module="module"
            :reviewer="review.reviewer"
            @approve-all="actions.approveAll(module)"
            @photo="actions.photo"
            @ba="actions.ba"
        />

        <ReviewNotesDialog v-model:open="notesOpen" :request="notesRequest" />
        <ReplacePhotoDialog v-if="review.urls.replace_photo" v-model:open="replaceOpen" :photo="replacing" :url="review.urls.replace_photo" @replaced="router.reload()" />
    </div>
</template>
