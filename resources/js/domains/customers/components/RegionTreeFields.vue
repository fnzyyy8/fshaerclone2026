<script setup lang="ts">
import { computed, onMounted } from 'vue';
import type { useCustomerForm } from '@/domains/customers/composables/useCustomerForm';
import FormField from '@/shared/components/form/FormField.vue';
import SelectInput from '@/shared/components/form/SelectInput.vue';
import TextInput from '@/shared/components/form/TextInput.vue';

// Provinsi → Kota → Kecamatan → Kelurahan (→ Padukuhan) limited to the chosen
// project's area. Changing a level clears the levels below it, and a level with
// a single choice is picked automatically.

const props = defineProps<{ state: ReturnType<typeof useCustomerForm> }>();
const { form, project } = props.state;

const levels = ['provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan', 'padukuhan'] as const;
type Level = (typeof levels)[number];

const labels: Record<Level, string> = {
    provinsi: 'Provinsi',
    kota_kabupaten: 'Kota/Kabupaten',
    kecamatan: 'Kecamatan',
    kelurahan: 'Kelurahan',
    padukuhan: 'Padukuhan/Desa',
};

/** Choices of each level for the values picked above it. */
const choices = computed<Record<Level, string[]>>(() => {
    const tree = project.value?.tree ?? {};
    const kota = tree[form.provinsi] ?? {};
    const kec = kota[form.kota_kabupaten] ?? {};
    const kel = kec[form.kecamatan] ?? {};
    const pad = project.value?.has_padukuhan_detail ? (kel[form.kelurahan] ?? []) : [];
    const sorted = (list: string[]) => [...list].sort((a, b) => a.localeCompare(b));
    return {
        provinsi: sorted(Object.keys(tree)),
        kota_kabupaten: sorted(Object.keys(kota)),
        kecamatan: sorted(Object.keys(kec)),
        kelurahan: sorted(Object.keys(kel)),
        padukuhan: Array.isArray(pad) ? sorted(pad) : [],
    };
});

const padukuhanIsList = computed(() => choices.value.padukuhan.length > 0);

/** Clear every level below `level`, auto-picking any level with exactly one choice. */
function cascadeFrom(level: Level | 'project'): void {
    const start = level === 'project' ? 0 : levels.indexOf(level) + 1;
    for (let i = start; i < levels.length; i++) {
        const next = levels[i]!;
        form[next] = '';
        const options = choices.value[next];
        if (options.length !== 1) break;
        form[next] = options[0]!;
    }
}

// A preselected project (users with one project) fills in its single-choice levels.
onMounted(() => {
    if (form.project_id && !form.provinsi) cascadeFrom('project');
});

defineExpose({ cascadeFrom });

const placeholder = (level: Level, index: number) => {
    if (index === 0) return form.project_id ? `-- Pilih ${labels[level]} --` : '-- Pilih Proyek dulu --';
    const parent = levels[index - 1]!;
    return form[parent] ? `-- Pilih ${labels[level]} --` : `-- Pilih ${labels[parent]} dulu --`;
};
const enabled = (index: number) => (index === 0 ? Boolean(form.project_id) : Boolean(form[levels[index - 1]!]));
</script>

<template>
    <FormField v-for="(level, index) in levels.slice(0, 4)" :key="level" :label="labels[level]" required :error="form.errors[level]">
        <SelectInput
            v-model="form[level]"
            :options="choices[level].map((name) => ({ value: name, label: name }))"
            :placeholder="placeholder(level, index)"
            :disabled="!enabled(index)"
            :invalid="!!form.errors[level]"
            required
            @change="cascadeFrom(level)"
        />
    </FormField>

    <FormField v-if="project?.has_padukuhan_detail" :label="labels.padukuhan" :required="padukuhanIsList" :error="form.errors.padukuhan">
        <SelectInput
            v-if="padukuhanIsList"
            v-model="form.padukuhan"
            :options="choices.padukuhan.map((name) => ({ value: name, label: name }))"
            :placeholder="placeholder('padukuhan', 4)"
            :disabled="!form.kelurahan"
            :invalid="!!form.errors.padukuhan"
            required
        />
        <TextInput v-else v-model="form.padukuhan" placeholder="Nama padukuhan/desa" :invalid="!!form.errors.padukuhan" />
    </FormField>
</template>
