<script setup lang="ts">
import { mdiAccountMultipleOutline, mdiCheckCircle, mdiClipboardClockOutline, mdiPipe } from '@mdi/js';
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import StatCard from '@/shared/components/ui/StatCard.vue';

// Tracer and CGP approval dashboard: /approvals/tracer and /approvals/cgp (was
// approvals/{tracer,cgp}/index.blade.php). Pending counts, shortcuts to the filtered customer
// list, and the latest approved photos.

const props = defineProps<{
    review: { reviewer: 'tracer' | 'cgp'; title: string; subtitle: string; customers_url: string; jalur_url: string | null };
    stats: { label: string; value: number; color: 'blue' | 'orange' | 'green' | 'purple' | 'red' | 'gray' }[];
    shortcuts: { module: 'sk' | 'sr' | 'gas_in'; title: string; hint: string; url: string }[];
    activities: { id: number; title: string; subtitle: string; approved_ago: string | null }[];
}>();

setLayoutProps({ title: props.review.title });

const moduleLook = {
    sk: { short: 'SK', class: 'bg-yellow-100 text-yellow-700' },
    sr: { short: 'SR', class: 'bg-blue-100 text-blue-700' },
    gas_in: { short: 'GI', class: 'bg-green-100 text-green-700' },
} as const;
</script>

<template>
    <Head :title="review.title" />

    <div class="space-y-6">
        <PageHeader :title="review.title" :subtitle="review.subtitle">
            <template #actions>
                <v-btn color="primary" variant="flat" :prepend-icon="mdiAccountMultipleOutline" @click="router.visit(review.customers_url)">Lihat Semua Pelanggan</v-btn>
                <v-btn v-if="review.jalur_url" color="purple" variant="tonal" :prepend-icon="mdiPipe" :href="review.jalur_url">Review Foto Jalur</v-btn>
            </template>
        </PageHeader>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
            <StatCard v-for="stat in stats" :key="stat.label" :label="stat.label" :value="stat.value" :icon="mdiClipboardClockOutline" :color="stat.color" />
        </div>

        <SectionCard title="Quick Actions">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <Link v-for="shortcut in shortcuts" :key="shortcut.module" :href="shortcut.url" class="flex items-center rounded-lg border border-gray-200 p-4 transition-colors hover:bg-gray-50">
                    <span class="mr-3 rounded-lg p-2 font-bold" :class="moduleLook[shortcut.module].class">{{ moduleLook[shortcut.module].short }}</span>
                    <div>
                        <h3 class="font-medium text-gray-900">{{ shortcut.title }}</h3>
                        <p class="text-sm text-gray-600">{{ shortcut.hint }}</p>
                    </div>
                </Link>
            </div>
        </SectionCard>

        <SectionCard title="Recent Approved Photos">
            <div v-if="activities.length" class="space-y-3">
                <div v-for="activity in activities" :key="activity.id" class="flex items-center justify-between gap-3 rounded-lg bg-gray-50 p-4">
                    <div class="flex min-w-0 items-center gap-3">
                        <v-icon :icon="mdiCheckCircle" color="success" />
                        <div class="min-w-0">
                            <h4 class="font-medium text-gray-900">{{ activity.title }}</h4>
                            <p class="truncate text-sm text-gray-600">{{ activity.subtitle }}</p>
                        </div>
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="text-sm text-gray-500">{{ activity.approved_ago }}</p>
                        <v-chip color="success" variant="tonal" size="x-small">Approved</v-chip>
                    </div>
                </div>
            </div>
            <EmptyState v-else title="Belum ada aktivitas" description="Mulai review foto untuk melihat aktivitas terbaru" />
        </SectionCard>
    </div>
</template>
