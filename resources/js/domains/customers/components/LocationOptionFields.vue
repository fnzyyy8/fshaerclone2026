<script setup lang="ts">
import { reactive, ref } from 'vue';
import type { useCustomerForm } from '@/domains/customers/composables/useCustomerForm';
import type { LocationLevel, LocationOptionItem, LocationOptions } from '@/domains/customers/types/customer';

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

/** The level's choices plus "+ Tambah ... baru" (once the parent level is chosen). */
function items(level: LocationLevel, index: number): { name: string; value: string }[] {
    const names = choices(level, index).map((o) => ({ name: o.name, value: o.name }));
    if (index > 0 && !form[levels[index - 1]!]) return names;
    return [...names, { name: `+ Tambah ${labels[level].toLowerCase()} baru...`, value: ADD_NEW }];
}

function onSelect(level: LocationLevel, value: string | null): void {
    // The select shows form[level], so picking "+ Tambah" leaves the current value shown.
    if (value === ADD_NEW) {
        adding[level] = true;
        draft[level] = '';
        return;
    }
    adding[level] = false;
    form[level] = value ?? '';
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
    <div v-for="(level, index) in levels" :key="level">
        <v-select
            :model-value="form[level] || null"
            :items="items(level, index)"
            item-title="name"
            item-value="value"
            :label="labels[level]"
            :placeholder="index === 0 || form[levels[index - 1]!] ? `-- Pilih ${labels[level]} --` : `-- Pilih ${labels[levels[index - 1]!]} dulu --`"
            :disabled="index > 0 && !form[levels[index - 1]!]"
            :error-messages="form.errors[level]"
            @update:model-value="onSelect(level, $event)"
        />
        <div v-if="adding[level]" class="mt-2 flex items-start gap-2">
            <v-text-field
                v-model="draft[level]"
                :label="`Nama ${labels[level].toLowerCase()} baru`"
                autofocus
                @keydown.enter.prevent="commit(level)"
            />
            <v-btn color="secondary" variant="flat" height="40" @click="commit(level)">OK</v-btn>
            <v-btn color="neutral" variant="outlined" height="40" @click="adding[level] = false">Batal</v-btn>
        </div>
    </div>

    <v-text-field
        v-if="!form.project_id || project?.has_padukuhan_detail"
        v-model="form.padukuhan"
        label="Padukuhan/Desa"
        placeholder="Nama padukuhan/desa"
        :error-messages="form.errors.padukuhan"
    />
</template>
