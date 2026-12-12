<script setup lang="ts">
import { mdiContentCopy, mdiDelete } from '@mdi/js';
import { computed } from 'vue';
import type { ProjectRegion } from '@/domains/projects/types/project';

// One coverage-area row: Prov / Kota / Kec / Kel (+ Padukuhan). The inputs use
// the <datalist>s rendered by ProjectRegionsSection for suggestions.

defineProps<{ index: number; withPadukuhan: boolean; removable: boolean; errors: Record<string, string | undefined> }>();
defineEmits<{ duplicate: []; remove: [] }>();

const row = defineModel<ProjectRegion>({ required: true });

const fields = computed(() => [
    { key: 'provinsi', label: 'Provinsi', list: 'dl-provinsi' },
    { key: 'kota_kabupaten', label: 'Kota/Kab', list: 'dl-kota' },
    { key: 'kecamatan', label: 'Kecamatan', list: 'dl-kecamatan' },
    { key: 'kelurahan', label: 'Kelurahan', list: 'dl-kelurahan' },
] as const);
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="bg-slate-50/70! p-3!">
        <!-- Inputs share the width equally; the two buttons keep their own width on the right. -->
        <div class="flex flex-col gap-3 lg:flex-row lg:items-start">
            <div class="grid min-w-0 flex-1 grid-cols-1 gap-3 sm:grid-cols-2" :class="withPadukuhan ? 'lg:grid-cols-5' : 'lg:grid-cols-4'">
                <!-- `list` reaches the <input>, so the <datalist> suggestions of LocationDatalists still work. -->
                <v-text-field
                    v-for="field in fields"
                    :key="field.key"
                    v-model="row[field.key]"
                    :label="`${field.label} *`"
                    :list="field.list"
                    :error-messages="errors[`regions.${index}.${field.key}`]"
                />
                <v-text-field v-if="withPadukuhan" v-model="row.padukuhan" label="Padukuhan/Desa" />
            </div>

            <div class="flex shrink-0 justify-end gap-1 lg:pt-0.5">
                <v-btn :icon="mdiContentCopy" variant="tonal" color="primary" size="small" rounded="lg" title="Duplikat baris ini (Prov/Kota/Kec sama)" aria-label="Duplikat baris" @click="$emit('duplicate')" />
                <v-btn :icon="mdiDelete" variant="tonal" color="error" size="small" rounded="lg" title="Hapus baris" aria-label="Hapus baris" :disabled="!removable" @click="$emit('remove')" />
            </div>
        </div>
    </v-card>
</template>
