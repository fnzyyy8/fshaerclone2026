<script setup lang="ts">
import { computed } from 'vue';
import type { ProjectRegion } from '@/domains/projects/types/project';
import FormField from '@/shared/components/form/FormField.vue';
import TextInput from '@/shared/components/form/TextInput.vue';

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
    <div class="rounded-xl border border-gray-200 bg-slate-50/70 p-3.5">
        <div class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:grid-cols-12">
            <FormField
                v-for="field in fields"
                :key="field.key"
                :label="field.label"
                required
                size="sm"
                :class="field.span"
                :error="errors[`regions.${index}.${field.key}`]"
            >
                <TextInput v-model="row[field.key]" size="sm" :list="field.list" :placeholder="field.label" required />
            </FormField>
            <FormField v-if="withPadukuhan" label="Padukuhan/Desa" size="sm" class="lg:col-span-2">
                <TextInput v-model="row.padukuhan" size="sm" placeholder="Padukuhan/Desa" />
            </FormField>

            <div class="flex items-center justify-end gap-1.5" :class="withPadukuhan ? 'lg:col-span-2' : 'lg:col-span-1'">
                <button
                    type="button"
                    title="Duplikat baris ini (Prov/Kota/Kec sama)"
                    class="rounded-lg border border-blue-200 bg-blue-50 p-2 text-xs text-blue-700 hover:bg-blue-100"
                    @click="$emit('duplicate')"
                >
                    <i class="fas fa-copy"></i>
                </button>
                <button
                    type="button"
                    title="Hapus baris"
                    :disabled="!removable"
                    class="rounded-lg border border-red-200 bg-red-50 p-2 text-xs text-red-700 hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-40"
                    @click="$emit('remove')"
                >
                    <i class="fas fa-trash"></i>
                </button>
            </div>
        </div>
    </div>
</template>
