<script setup lang="ts">
import { reactive, ref } from 'vue';
import type { useCustomerForm } from '@/domains/customers/composables/useCustomerForm';
import type { LocationLevel, LocationOptionItem, LocationOptions } from '@/domains/customers/types/customer';
import FormField from '@/shared/components/form/FormField.vue';
import TextInput from '@/shared/components/form/TextInput.vue';

// Provinsi → Kota → Kecamatan → Kelurahan from the global location list (edit
// form). Each level is filtered by its parent and can take a new name with
// "+ Tambah ... baru"; the server saves new names when the form is submitted.

const props = defineProps<{ state: ReturnType<typeof useCustomerForm>; options: LocationOptions }>();
const { form, project } = props.state;

const levels: LocationLevel[] = ['provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan'];
const labels: Record<LocationLevel, string> = { provinsi: 'Provinsi', kota_kabupaten: 'Kota/Kabupaten', kecamatan: 'Kecamatan', kelurahan: 'Kelurahan' };
const ADD_NEW = '__add_new__';

const list = ref<LocationOptions>({
    provinsi: [...props.options.provinsi],
    kota_kabupaten: [...props.options.kota_kabupaten],
    kecamatan: [...props.options.kecamatan],
    kelurahan: [...props.options.kelurahan],
});
const adding = reactive<Record<LocationLevel, boolean>>({ provinsi: false, kota_kabupaten: false, kecamatan: false, kelurahan: false });
const draft = reactive<Record<LocationLevel, string>>({ provinsi: '', kota_kabupaten: '', kecamatan: '', kelurahan: '' });
let tempId = -1;

const same = (a: string, b: string) => a.trim().toLowerCase() === b.trim().toLowerCase();

function selected(level: LocationLevel): LocationOptionItem | null {
    return form[level] ? (list.value[level].find((o) => same(o.name, form[level])) ?? null) : null;
}

function choices(level: LocationLevel, index: number): LocationOptionItem[] {
    if (index === 0) return list.value.provinsi;
    const parent = selected(levels[index - 1]!);
    return parent ? list.value[level].filter((o) => o.parent_id === parent.id) : [];
}

function clearBelow(level: LocationLevel): void {
    levels.slice(levels.indexOf(level) + 1).forEach((l) => (form[l] = ''));
}

function onSelect(level: LocationLevel, event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    if (value === ADD_NEW) {
        adding[level] = true;
        draft[level] = '';
        (event.target as HTMLSelectElement).value = form[level];
        return;
    }
    adding[level] = false;
    form[level] = value;
    clearBelow(level);
}

function commit(level: LocationLevel): void {
    const name = draft[level].trim();
    if (!name) return;
    const index = levels.indexOf(level);
    const parentId = index === 0 ? null : (selected(levels[index - 1]!)?.id ?? null);
    const existing = list.value[level].find((o) => same(o.name, name) && o.parent_id === parentId);
    if (!existing) {
        list.value[level].push({ id: tempId--, parent_id: parentId, name });
        list.value[level].sort((a, b) => a.name.localeCompare(b.name));
    }
    form[level] = existing?.name ?? name;
    clearBelow(level);
    adding[level] = false;
}

/** Called before submit so a typed but not confirmed name is not lost. */
function commitPending(): void {
    levels.forEach((level) => adding[level] && draft[level].trim() && commit(level));
}

// Use the stored spelling of the customer's current values, so the selects show them.
levels.forEach((level, index) => {
    const match = choices(level, index).find((o) => same(o.name, form[level]));
    if (match) form[level] = match.name;
});
form.defaults({ provinsi: form.provinsi, kota_kabupaten: form.kota_kabupaten, kecamatan: form.kecamatan, kelurahan: form.kelurahan });

defineExpose({ commitPending });
</script>

<template>
    <FormField v-for="(level, index) in levels" :key="level" :label="labels[level]" :error="form.errors[level]">
        <select
            :value="form[level]"
            :disabled="index > 0 && !form[levels[index - 1]!]"
            class="w-full rounded-lg border bg-white px-3.5 py-2 text-sm focus:border-transparent focus:ring-2 focus:ring-aergas-orange disabled:bg-gray-100"
            :class="form.errors[level] ? 'border-red-400' : 'border-gray-300'"
            @change="onSelect(level, $event)"
        >
            <option value="">{{ index === 0 || form[levels[index - 1]!] ? `-- Pilih ${labels[level]} --` : `-- Pilih ${labels[levels[index - 1]!]} dulu --` }}</option>
            <option v-for="option in choices(level, index)" :key="option.id" :value="option.name">{{ option.name }}</option>
            <option v-if="index === 0 || form[levels[index - 1]!]" :value="ADD_NEW">+ Tambah {{ labels[level].toLowerCase() }} baru...</option>
        </select>
        <div v-if="adding[level]" class="mt-2 flex gap-2">
            <TextInput v-model="draft[level]" :placeholder="`Nama ${labels[level].toLowerCase()} baru`" @keydown.enter.prevent="commit(level)" />
            <button type="button" class="rounded-lg bg-aergas-navy px-3 text-sm text-white hover:bg-aergas-navy-dark" @click="commit(level)">OK</button>
            <button type="button" class="rounded-lg border border-gray-300 px-3 text-sm text-gray-600 hover:bg-gray-100" @click="adding[level] = false">Batal</button>
        </div>
    </FormField>

    <FormField v-if="!form.project_id || project?.has_padukuhan_detail" label="Padukuhan/Desa" :error="form.errors.padukuhan">
        <TextInput v-model="form.padukuhan" placeholder="Nama padukuhan/desa" :invalid="!!form.errors.padukuhan" />
    </FormField>
</template>
