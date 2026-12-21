<script setup lang="ts">
import type { PneumaticValues } from '@/domains/modules/types/form';

// Pneumatic test of the SK / SR create / edit form, both required (HasPneumaticTest::pneumaticRules):
// tekanan uji in bar (decimal), holding time in whole minutes. Not in the Excel report.

defineProps<{ disabled?: boolean }>();

const values = defineModel<PneumaticValues>({ required: true });
</script>

<template>
    <v-text-field v-model="values.tekanan_uji" type="number" min="0" max="1000" step="0.01" label="Tekanan Uji (bar) *" :disabled="disabled" />
    <v-text-field v-model="values.holding_time" type="number" min="1" max="1440" step="1" label="Holding Time (menit) *" :disabled="disabled" />
</template>
