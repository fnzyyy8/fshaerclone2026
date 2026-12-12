<script setup lang="ts">
import { mdiInformationOutline } from '@mdi/js';
import { computed } from 'vue';
import type { ProjectStorage } from '@/domains/projects/types/project';
import { formatFileSize } from '@/shared/utils/format';

// "Memori" cell: total storage of the project, with the breakdown (photos per module,
// signatures, SPK, database) in a tooltip.

const props = defineProps<{ storage: ProjectStorage | null }>();

const parts = computed(() =>
    Object.entries(props.storage?.breakdown ?? {})
        .filter(([, bytes]) => bytes > 0)
        .sort(([, a], [, b]) => b - a),
);
</script>

<template>
    <div v-if="storage" class="whitespace-nowrap">
        <v-tooltip location="right" max-width="280">
            <template #activator="{ props: tooltip }">
                <span v-bind="tooltip" class="inline-flex cursor-help items-center gap-1 font-semibold text-gray-900">
                    {{ formatFileSize(storage.total_bytes) }}
                    <v-icon :icon="mdiInformationOutline" size="14" class="text-gray-400" />
                </span>
            </template>
            <div class="space-y-0.5 text-xs">
                <div v-for="[label, bytes] in parts" :key="label" class="flex justify-between gap-4">
                    <span>{{ label }}</span><span class="font-medium">{{ formatFileSize(bytes) }}</span>
                </div>
                <div v-if="parts.length === 0">Belum ada data.</div>
            </div>
        </v-tooltip>
        <div class="text-xs text-gray-500">{{ storage.file_count }} file · {{ storage.measured_at }}</div>
    </div>
    <span v-else class="text-xs text-gray-400">Belum diukur</span>
</template>
