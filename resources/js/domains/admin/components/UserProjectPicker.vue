<script setup lang="ts">
import type { UserProject } from '@/domains/admin/types/user';

// Checkbox list of the projects an account belongs to (v-model = project ids).

defineProps<{ projects: UserProject[] }>();

const model = defineModel<number[]>({ required: true });
</script>

<template>
    <div class="max-h-44 space-y-1 overflow-y-auto rounded-lg border border-gray-200 bg-slate-50/50 p-2">
        <label
            v-for="project in projects"
            :key="project.id"
            class="flex cursor-pointer items-center justify-between gap-2 rounded-md border border-transparent p-2 hover:border-gray-200 hover:bg-white"
        >
            <span class="flex min-w-0 items-center gap-2">
                <input
                    v-model="model"
                    type="checkbox"
                    :value="project.id"
                    class="h-4 w-4 shrink-0 rounded-sm border-gray-300 text-aergas-orange focus:ring-aergas-orange"
                />
                <span class="truncate text-sm text-gray-800">{{ project.nama_proyek }}</span>
            </span>
            <span class="shrink-0 rounded-sm bg-blue-50 px-2 py-0.5 font-mono text-[11px] text-blue-700">{{ project.kode_proyek }}</span>
        </label>
        <div v-if="projects.length === 0" class="p-2 text-xs text-amber-700">
            Belum ada proyek yang terdaftar. Tambahkan proyek terlebih dahulu di menu <strong>Management &rarr; Proyek</strong>.
        </div>
    </div>
</template>
