<script setup lang="ts">
import { mdiAccountOutline, mdiCalendarOutline, mdiClockOutline } from '@mdi/js';
import type { ModuleRecordDetail } from '@/domains/modules/types/record';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';

// Module data of a record (who, when, status, module-specific fields) and its review progress.

defineProps<{ title: string; record: ModuleRecordDetail }>();
</script>

<template>
    <SectionCard :title="title" icon="info-circle" :description="record.info.subtitle">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <div class="text-xs text-gray-500">Dibuat oleh</div>
                <div class="mt-1 flex items-center gap-2">
                    <v-avatar color="primary" variant="tonal" size="32"><v-icon :icon="mdiAccountOutline" size="18" /></v-avatar>
                    <div>
                        <div class="text-sm font-medium text-gray-900">{{ record.info.created_by ?? '-' }}</div>
                        <div v-if="record.info.created_by_role" class="text-xs text-gray-500">{{ record.info.created_by_role }}</div>
                    </div>
                </div>
            </div>
            <div>
                <div class="text-xs text-gray-500">{{ record.info.date_label }}</div>
                <div class="mt-1 flex items-center gap-2 text-sm font-medium text-gray-900">
                    <v-icon :icon="mdiCalendarOutline" size="18" color="primary" />{{ record.info.date ?? 'Belum ditentukan' }}
                </div>
                <div v-if="record.info.date_ago" class="text-xs text-gray-500">{{ record.info.date_ago }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Status</div>
                <div class="mt-1"><StatusBadge :status="record.module_status" size="md" /></div>
            </div>
            <div>
                <div class="text-xs text-gray-500">Dibuat</div>
                <div class="mt-1 flex items-center gap-2 text-sm font-medium text-gray-900">
                    <v-icon :icon="mdiClockOutline" size="18" color="primary" />{{ record.info.created_at ?? '-' }}
                </div>
                <div v-if="record.info.created_ago" class="text-xs text-gray-500">{{ record.info.created_ago }}</div>
            </div>
            <div v-for="item in record.info.extra" :key="item.label" class="sm:col-span-2 lg:col-span-1">
                <div class="text-xs text-gray-500">{{ item.label }}</div>
                <div class="mt-1 text-sm font-medium whitespace-pre-line text-gray-900">{{ item.value }}</div>
            </div>
        </div>

        <div
            v-if="record.progress.tracer_approved_at || record.progress.cgp_approved_at || record.progress.tracer_rejected_count || record.progress.cgp_rejected_count"
            class="mt-5 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-4"
        >
            <span class="mr-1 text-sm font-medium text-gray-700">Progress:</span>
            <v-chip v-if="record.progress.tracer_approved_at" color="#9333ea" variant="tonal" size="small" label>Tracer: {{ record.progress.tracer_approved_at }}</v-chip>
            <v-chip v-if="record.progress.cgp_approved_at" color="#16a34a" variant="tonal" size="small" label>CGP: {{ record.progress.cgp_approved_at }}</v-chip>
            <v-chip v-if="record.progress.tracer_rejected_count" color="#dc2626" variant="tonal" size="small" label>
                Ditolak tracer: {{ record.progress.tracer_rejected_count }} foto
            </v-chip>
            <v-chip v-if="record.progress.cgp_rejected_count" color="#ea580c" variant="tonal" size="small" label>
                Ditolak CGP: {{ record.progress.cgp_rejected_count }} foto
            </v-chip>
        </div>
    </SectionCard>
</template>
