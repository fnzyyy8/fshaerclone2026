<script setup lang="ts">
import type { ProjectListItem } from '@/domains/projects/types/project';

// "Cakupan Wilayah" cell of the project table.

defineProps<{ project: ProjectListItem }>();
</script>

<template>
    <div class="max-w-xs space-y-1 text-xs text-gray-700">
        <div v-if="project.region_summary.provinsi.length">
            <span class="font-semibold text-gray-500">Prov:</span> {{ project.region_summary.provinsi.join(', ') }}
        </div>
        <div v-if="project.region_summary.kota_kabupaten.length">
            <span class="font-semibold text-gray-500">Kota/Kab:</span> {{ project.region_summary.kota_kabupaten.join(', ') }}
        </div>
        <div class="flex flex-wrap gap-1 pt-0.5">
            <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-medium text-blue-700">{{ project.region_summary.kecamatan.length }} Kec</span>
            <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700">{{ project.region_summary.kelurahan.length }} Kel</span>
            <span v-if="project.has_padukuhan_detail" class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                {{ project.region_summary.padukuhan.length }} Padukuhan/Desa
            </span>
        </div>
    </div>
</template>
