<script setup lang="ts">
import type { GasInMeterValues } from '@/domains/modules/types/form';
import MonthPickerField from '@/shared/components/form/MonthPickerField.vue';

// Gas meter readings of the Gas In create / edit form, all optional (GasInData::meterRules):
// awal kalibrasi as month + year ("YYYY-MM"), stand meter awal (m³), tekanan (mbar), suhu (°C).
// The units sit in the labels, so they show while the fields are empty too.

defineProps<{ disabled?: boolean }>();

const values = defineModel<GasInMeterValues>({ required: true });
</script>

<template>
    <MonthPickerField v-model="values.awal_kalibrasi" label="Awal Kalibrasi (bulan & tahun)" :disabled="disabled" />
    <v-text-field v-model="values.stand_meter_awal" type="number" min="0" step="0.001" label="Stand Meter Awal (m³)" :disabled="disabled" />
    <v-text-field v-model="values.tekanan" type="number" min="0" step="0.01" label="Tekanan (mbar)" :disabled="disabled" />
    <v-text-field v-model="values.suhu" type="number" step="0.01" label="Suhu (°C)" :disabled="disabled" />
</template>
