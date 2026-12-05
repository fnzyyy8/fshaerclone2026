<script setup lang="ts">
import type { ProjectListItem } from '@/domains/projects/types/project';

// "SPK & Periode" cell of the project table.

defineProps<{ project: ProjectListItem }>();
</script>

<template>
    <div v-if="project.spks.length > 0" class="space-y-1.5">
        <div v-for="spk in project.spks" :key="spk.id" class="border-l-2 border-aergas-orange pl-2 text-xs">
            <div class="font-semibold text-gray-800">
                {{ spk.judul_spk }}
                <span v-if="spk.nomor_spk" class="font-normal text-gray-600">— {{ spk.nomor_spk }}</span>
            </div>
            <div v-if="spk.keterangan" class="text-[11px] text-gray-500">{{ spk.keterangan }}</div>
            <a v-if="spk.file_url" :href="spk.file_url" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-[11px] text-aergas-orange hover:underline">
                <i class="fas fa-file-pdf"></i><span>Lihat File</span>
            </a>
        </div>
    </div>
    <template v-else>
        <div class="font-medium text-gray-800">{{ project.nomor_spk || '-' }}</div>
        <a v-if="project.spk_url" :href="project.spk_url" target="_blank" rel="noopener" class="mt-0.5 inline-flex items-center gap-1 text-xs text-aergas-orange hover:underline">
            <i class="fas fa-file-pdf"></i><span>Lihat File SPK</span>
        </a>
    </template>
    <div class="mt-1.5 text-xs text-gray-500">
        <i class="fas fa-calendar-alt mr-1"></i>{{ project.tanggal_mulai ?? '-' }} s/d {{ project.tanggal_selesai ?? '-' }}
    </div>
</template>
