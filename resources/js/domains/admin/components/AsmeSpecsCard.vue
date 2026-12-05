<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { saveAsmeSpecs } from '@/domains/admin/services/settingsApi';
import type { AsmeMaterial, AsmeSpecs } from '@/domains/admin/types/settings';
import FormField from '@/shared/components/form/FormField.vue';
import TextareaInput from '@/shared/components/form/TextareaInput.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
import { useToast } from '@/shared/composables/useToast';

// Design code, notes and BOM material specs printed on the SK/SR isometric PDFs.

const props = defineProps<{ initial: AsmeSpecs }>();

const toast = useToast();
// JSON copy: structuredClone() cannot copy the reactive props proxy.
const specs = reactive<AsmeSpecs>(JSON.parse(JSON.stringify(props.initial)));
const tab = ref<'sk' | 'sr'>('sk');
const saving = ref(false);

const fields = {
    sk: ['panjang_pipa_gl_medium_m', 'qty_elbow_1_2_galvanis', 'qty_sockdraft_galvanis_1_2', 'qty_ball_valve_1_2', 'qty_nipel_selang_1_2', 'qty_elbow_reduce_3_4_1_2', 'qty_long_elbow_3_4_male_female', 'qty_klem_pipa_1_2', 'qty_double_nipple_1_2', 'qty_seal_tape', 'qty_tee_1_2'],
    sr: ['qty_tapping_saddle', 'qty_coupler_20mm', 'panjang_pipa_pe_20mm_m', 'qty_elbow_90x20', 'qty_transition_fitting', 'panjang_pondasi_tiang_sr_m', 'panjang_pipa_galvanize_3_4_m', 'qty_klem_pipa', 'qty_ball_valve_3_4', 'qty_double_nipple_3_4', 'qty_long_elbow_3_4', 'qty_regulator_service', 'qty_coupling_mgrt', 'qty_meter_gas_rumah_tangga', 'panjang_casing_1_inch_m', 'qty_sealtape'],
};
const columns: { key: keyof AsmeMaterial; label: string; width?: string }[] = [
    { key: 'label', label: 'Nama Material' },
    { key: 'size', label: 'Size / NPS', width: 'w-28' },
    { key: 'spec', label: 'Material Spec (ASTM/ASME)' },
    { key: 'schedule', label: 'Sch / Rating', width: 'w-28' },
    { key: 'unit', label: 'Unit', width: 'w-20' },
];
const rows = computed(() => fields[tab.value].filter((f) => specs.materials[f]));

async function save(): Promise<void> {
    saving.value = true;
    const result = await saveAsmeSpecs(specs);
    saving.value = false;
    if (!result.success) return void toast.error(result.message ?? 'Gagal menyimpan spesifikasi ASME B31.3');
    if (result.data) Object.assign(specs, result.data);
    toast.success(result.message ?? 'Spesifikasi ASME B31.3 berhasil disimpan');
}
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-lg">
        <div class="mb-4 flex items-center gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-linear-to-br from-slate-800 to-aergas-navy"><i class="fas fa-drafting-compass text-aergas-orange"></i></div>
            <div>
                <h2 class="text-xl font-semibold text-gray-900">Spesifikasi Isometrik (ASME B31.3)</h2>
                <p class="text-sm text-gray-600">Atur standar desain, catatan umum, dan spesifikasi material Bill of Materials (BOM) untuk PDF Isometrik SK & SR</p>
            </div>
        </div>

        <form class="space-y-5" @submit.prevent="save">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <FormField label="Design Code" required><TextInput v-model="specs.design_code" required maxlength="120" placeholder="ASME B31.3" /></FormField>
                <FormField label="Test Standard" required><TextInput v-model="specs.test_standard" required maxlength="200" placeholder="Pneumatic Test per ASME B31.3 Para. 345.5" /></FormField>
                <FormField label="Pressure Rating" required><TextInput v-model="specs.pressure_rating" required maxlength="150" placeholder="Low Pressure Natural Gas Distribution" /></FormField>
            </div>
            <FormField label="General Notes (Dicetak di Lembar Isometrik)">
                <TextareaInput v-model="specs.general_notes" rows="3" maxlength="3000" class="font-mono text-xs" placeholder="1. ALL DIMENSIONS IN METERS UNLESS OTHERWISE NOTED..." />
            </FormField>

            <div>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-gray-800">Spesifikasi Material BOM</span>
                    <div class="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-xs">
                        <button
                            v-for="key in ['sk', 'sr'] as const"
                            :key="key"
                            type="button"
                            class="rounded-md px-3 py-1 font-semibold transition-colors"
                            :class="tab === key ? 'bg-aergas-navy text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                            @click="tab = key"
                        >
                            Material {{ key.toUpperCase() }}
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto rounded-lg border border-gray-200">
                    <table class="min-w-full divide-y divide-gray-200 text-xs">
                        <thead class="bg-gray-50">
                            <tr><th v-for="col in columns" :key="col.key" class="px-3 py-2 text-left font-semibold text-gray-600" :class="col.width">{{ col.label }}</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white">
                            <tr v-for="field in rows" :key="field" class="hover:bg-gray-50">
                                <td v-for="col in columns" :key="col.key" class="px-3 py-1.5">
                                    <input v-model="specs.materials[field]![col.key]" type="text" class="w-full rounded-sm border border-gray-200 px-2 py-1 text-xs focus:ring-1 focus:ring-aergas-orange" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex justify-end pt-1">
                <button type="submit" :disabled="saving" class="inline-flex items-center gap-2 rounded-lg bg-linear-to-r from-slate-800 to-aergas-orange px-5 py-2.5 text-sm font-medium text-white hover:shadow-lg disabled:opacity-50">
                    <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                    <span>{{ saving ? 'Menyimpan...' : 'Simpan Spesifikasi ASME B31.3' }}</span>
                </button>
            </div>
        </form>
    </div>
</template>
