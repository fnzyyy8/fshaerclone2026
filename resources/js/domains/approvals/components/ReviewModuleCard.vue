<script setup lang="ts">
import { mdiCheckAll } from '@mdi/js';
import BaReviewSection from '@/domains/approvals/components/BaReviewSection.vue';
import ReviewPhotoCard from '@/domains/approvals/components/ReviewPhotoCard.vue';
import type { BaReviewItem, Reviewer, ReviewModule, ReviewPhoto } from '@/domains/approvals/types/photo-review';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';

// One SK / SR / Gas In card of the review page: header with "Approve All", generated BA,
// (CGP) module information and materials, then the photo slots.

defineProps<{ module: ReviewModule; reviewer: Reviewer }>();

const emit = defineEmits<{
    approveAll: [];
    photo: [action: 'approve' | 'reject' | 'rejectModule' | 'replace' | 'revert', photo: ReviewPhoto];
    ba: [action: 'approve' | 'reject' | 'revert', ba: BaReviewItem];
}>();
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="shadow-xs" :class="{ 'opacity-60': !module.available }">
        <div class="flex flex-col gap-3 border-b border-gray-200 p-6 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-gray-900">{{ module.title }}</h2>
                <p v-if="module.subtitle" class="text-sm text-gray-600">{{ module.subtitle }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <v-chip v-if="module.badge" :color="module.badge.color" variant="tonal" size="small">{{ module.badge.text }}</v-chip>
                <v-btn v-if="module.can_approve_all" color="success" variant="flat" :prepend-icon="mdiCheckAll" @click="emit('approveAll')">
                    Approve All {{ module.label }}
                </v-btn>
            </div>
        </div>

        <BaReviewSection
            :module="module.key"
            :items="module.ba_reviews"
            :reviewer="reviewer"
            @review="(ba, action) => emit('ba', action, ba)"
            @revert="(ba) => emit('ba', 'revert', ba)"
        />

        <div v-if="module.info" class="border-b border-gray-200 p-6">
            <h3 class="mb-4 text-base font-semibold text-gray-900"><i class="fas fa-info-circle mr-2 text-aergas-orange"></i>{{ module.label }} Information</h3>
            <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
                <div>
                    <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">Created By</div>
                    <div class="font-semibold text-gray-900">{{ module.info.created_by ?? '-' }}</div>
                    <div v-if="module.info.created_by_role" class="text-xs text-gray-500">{{ module.info.created_by_role }}</div>
                </div>
                <div>
                    <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">{{ module.info.date_label }}</div>
                    <div class="font-semibold text-gray-900">{{ module.info.date ?? 'Belum ditentukan' }}</div>
                    <div v-if="module.info.date_relative" class="text-xs text-gray-500">{{ module.info.date_relative }}</div>
                </div>
                <div>
                    <div class="mb-1 text-xs font-medium tracking-wide text-gray-500 uppercase">Status</div>
                    <StatusBadge :status="module.info.status" />
                </div>
                <div>
                    <div class="text-xs font-medium tracking-wide text-gray-500 uppercase">Created At</div>
                    <div class="font-semibold text-gray-900">{{ module.info.created_at ?? '-' }}</div>
                    <div v-if="module.info.created_at_relative" class="text-xs text-gray-500">{{ module.info.created_at_relative }}</div>
                </div>
            </div>
        </div>

        <div v-if="module.materials" class="border-b border-gray-200 p-6">
            <h3 class="mb-4 text-base font-semibold text-gray-900"><i class="fas fa-clipboard-list mr-2 text-aergas-orange"></i>Material {{ module.label }}</h3>
            <div v-if="!module.materials.items.length" class="py-6 text-center text-gray-500">Belum ada data material</div>
            <template v-else>
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    <div v-for="item in module.materials.items" :key="item.label" class="rounded-lg border bg-gray-50 p-4">
                        <div class="mb-1 text-xs text-gray-500">{{ item.label }}</div>
                        <div class="text-lg font-bold text-gray-800">
                            {{ item.value }} <span class="text-sm font-normal text-gray-600">{{ item.unit }}</span>
                        </div>
                    </div>
                </div>
                <div v-if="module.materials.pipe_total" class="mt-6 flex items-center justify-between rounded-lg border border-green-200 bg-green-50 p-4">
                    <span class="font-medium text-green-800">Total Panjang Pipa:</span>
                    <span class="text-lg font-bold text-green-900">{{ module.materials.pipe_total.toFixed(2) }} meter</span>
                </div>
            </template>
        </div>

        <div class="p-6">
            <div v-if="module.photos_title" class="mb-4 flex items-center justify-between gap-2">
                <h3 class="text-base font-semibold text-gray-900"><i class="fas fa-images mr-2 text-aergas-orange"></i>{{ module.photos_title }}</h3>
            </div>
            <div v-if="module.photos.length" class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                <ReviewPhotoCard
                    v-for="photo in module.photos"
                    :key="photo.field"
                    :photo="photo"
                    :reviewer="reviewer"
                    @approve="emit('photo', 'approve', photo)"
                    @reject="emit('photo', 'reject', photo)"
                    @reject-module="emit('photo', 'rejectModule', photo)"
                    @replace="emit('photo', 'replace', photo)"
                    @revert="emit('photo', 'revert', photo)"
                />
            </div>
            <div v-else class="py-8 text-center">
                <i class="fas fa-images text-4xl text-gray-300"></i>
                <h4 class="mt-2 text-sm font-medium text-gray-900">Belum ada foto untuk {{ module.label }}</h4>
                <p class="mt-1 text-sm text-gray-500">{{ module.empty_text }}</p>
            </div>
        </div>
    </v-card>
</template>
