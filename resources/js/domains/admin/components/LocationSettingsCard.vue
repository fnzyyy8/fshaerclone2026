<script setup lang="ts">
import LocationOptionColumn from '@/domains/admin/components/LocationOptionColumn.vue';
import { useLocationOptions } from '@/domains/admin/composables/useLocationOptions';
import type { LocationDefaults, LocationLevel, LocationOptionGroups } from '@/domains/admin/types/settings';
import FormField from '@/shared/components/form/FormField.vue';
import SelectInput from '@/shared/components/form/SelectInput.vue';

// "Pengaturan Wilayah Default" + the grouped location option editor.

const props = defineProps<{ options: LocationOptionGroups; defaults: LocationDefaults }>();

const loc = useLocationOptions(props.options, props.defaults);
const { defaults, selected, adding } = loc;

const toChoices = (list: { name: string }[]) => list.map((o) => ({ value: o.name, label: o.name }));

const columns: { level: LocationLevel; title: string; parent?: LocationLevel; add: string; noParent: string; empty: string }[] = [
    { level: 'provinsi', title: '1. Provinsi', add: 'Tambah provinsi (mis. DKI Jakarta)...', noParent: '', empty: 'Belum ada provinsi' },
    { level: 'kota_kabupaten', title: '2. Kota / Kabupaten', parent: 'provinsi', add: 'Tambah kota di', noParent: 'Pilih provinsi', empty: 'Belum ada kota/kabupaten di provinsi ini' },
    { level: 'kecamatan', title: '3. Kecamatan', parent: 'kota_kabupaten', add: 'Tambah kecamatan di', noParent: 'Pilih kota/kabupaten', empty: 'Belum ada kecamatan di kota ini' },
    { level: 'kelurahan', title: '4. Kelurahan', parent: 'kecamatan', add: 'Tambah kelurahan di', noParent: 'Pilih kecamatan', empty: 'Belum ada kelurahan di kecamatan ini' },
];
</script>

<template>
    <div class="rounded-xl border border-orange-100 bg-white p-6 shadow-lg">
        <div class="mb-4 flex items-center gap-3">
            <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-linear-to-br from-aergas-navy to-aergas-orange"><i class="fas fa-map-marked-alt text-white"></i></div>
            <div>
                <h2 class="text-xl font-semibold text-gray-900">Pengaturan Wilayah Default</h2>
                <p class="text-sm text-gray-600">Digunakan sebagai default pada form Calon Pelanggan dan fallback dokumen Berita Acara</p>
            </div>
        </div>

        <form class="space-y-4" @submit.prevent="loc.saveDefaults">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <FormField label="Provinsi Default" required>
                    <SelectInput
                        v-model="defaults.provinsi"
                        :options="toChoices(loc.options.value.provinsi)"
                        placeholder="-- Pilih Provinsi --"
                        required
                        @change="(defaults.kota_kabupaten = ''), (defaults.kecamatan = '')"
                    />
                </FormField>
                <FormField label="Kota / Kabupaten Default" required>
                    <SelectInput
                        v-model="defaults.kota_kabupaten"
                        :options="toChoices(loc.defaultKotaOptions.value)"
                        :placeholder="defaults.provinsi ? '-- Pilih Kota/Kabupaten --' : '-- Pilih Provinsi dulu --'"
                        :disabled="!defaults.provinsi"
                        required
                        class="disabled:bg-gray-100"
                        @change="defaults.kecamatan = ''"
                    />
                </FormField>
                <FormField label="Kecamatan Default" required>
                    <SelectInput
                        v-model="defaults.kecamatan"
                        :options="toChoices(loc.defaultKecamatanOptions.value)"
                        :placeholder="defaults.kota_kabupaten ? '-- Pilih Kecamatan --' : '-- Pilih Kota dulu --'"
                        :disabled="!defaults.kota_kabupaten"
                        required
                        class="disabled:bg-gray-100"
                    />
                </FormField>
            </div>
            <div class="flex justify-end pt-2">
                <button type="submit" :disabled="loc.savingDefaults.value" class="flex items-center gap-2 rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-5 py-2.5 text-white hover:shadow-lg disabled:opacity-50">
                    <i class="fas" :class="loc.savingDefaults.value ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                    <span>{{ loc.savingDefaults.value ? 'Menyimpan...' : 'Simpan Pengaturan Wilayah' }}</span>
                </button>
            </div>
        </form>

        <hr class="my-6 border-gray-200" />

        <h3 class="mb-1 text-base font-semibold text-gray-900">Daftar Opsi Wilayah Berkelompok (Provinsi → Kota → Kecamatan → Kelurahan)</h3>
        <p class="mb-4 text-sm text-gray-600">
            Klik salah satu item untuk mengelola sub-wilayah di bawahnya. Opsi yang sudah digunakan pada data/dokumen pelanggan, menjadi default, atau masih memiliki sub-wilayah tidak dapat dihapus.
        </p>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <LocationOptionColumn
                v-for="col in columns"
                :key="col.level"
                :title="col.title"
                :parent-name="col.parent ? loc.nameOf(col.parent) : undefined"
                :options="loc.visible(col.level)"
                :selected-id="selected[col.level]"
                :enabled="!col.parent || !!selected[col.parent]"
                :placeholder="!col.parent ? col.add : selected[col.parent] ? `${col.add} ${loc.nameOf(col.parent)}...` : `${col.noParent} dulu...`"
                :empty-text="col.parent && !selected[col.parent] ? `${col.noParent} terlebih dahulu` : col.empty"
                :adding="adding[col.level]"
                :selectable="col.level !== 'kelurahan'"
                @select="(id) => loc.select(col.level, id)"
                @add="async (name, done) => done(await loc.add(col.level, name))"
                @delete="(option) => loc.remove(col.level, option)"
            />
        </div>
    </div>
</template>
