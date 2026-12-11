<script setup lang="ts">
import { mdiContentCopy, mdiDelete } from '@mdi/js';
import { computed } from 'vue';
import type { ProjectRegion } from '@/domains/projects/types/project';

// One coverage-area row: Prov / Kota / Kec / Kel (+ Padukuhan). The inputs use
// the <datalist>s rendered by ProjectRegionsSection for suggestions.

const props = defineProps<{ index: number; withPadukuhan: boolean; removable: boolean; errors: Record<string, string | undefined> }>();
defineEmits<{ duplicate: []; remove: [] }>();

const row = defineModel<ProjectRegion>({ required: true });

const fields = computed(() => [
    { key: 'provinsi', label: 'Provinsi', list: 'dl-provinsi', span: props.withPadukuhan ? 'lg:col-span-2' : 'lg:col-span-3' },
    { key: 'kota_kabupaten', label: 'Kota/Kab', list: 'dl-kota', span: props.withPadukuhan ? 'lg:col-span-2' : 'lg:col-span-3' },
    { key: 'kecamatan', label: 'Kecamatan', list: 'dl-kecamatan', span: 'lg:col-span-2' },
    { key: 'kelurahan', label: 'Kelurahan', list: 'dl-kelurahan', span: props.withPadukuhan ? 'lg:col-span-2' : 'lg:col-span-3' },
] as const);
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="bg-slate-50/70! p-3.5!">
        <div class="grid grid-cols-1 items-start gap-3 sm:grid-cols-2 lg:grid-cols-12">
            <!-- `list` reaches the <input>, so the <datalist> suggestions of LocationDatalists still work. -->
            <v-text-field
                v-for="field in fields"
                :key="field.key"
                v-model="row[field.key]"
                :label="`${field.label} *`"
                :list="field.list"
                :class="field.span"
                :error-messages="errors[`regions.${index}.${field.key}`]"
            />
            <v-text-field v-if="withPadukuhan" v-model="row.padukuhan" label="Padukuhan/Desa" class="lg:col-span-2" />

            <div class="flex items-center justify-end gap-1 pt-1" :class="withPadukuhan ? 'lg:col-span-2' : 'lg:col-span-1'">
                <v-btn :icon="mdiContentCopy" variant="tonal" color="primary" size="small" rounded="lg" title="Duplikat baris ini (Prov/Kota/Kec sama)" @click="$emit('duplicate')" />
                <v-btn :icon="mdiDelete" variant="tonal" color="error" size="small" rounded="lg" title="Hapus baris" :disabled="!removable" @click="$emit('remove')" />
            </div>
        </div>
    </v-card>
</template>
