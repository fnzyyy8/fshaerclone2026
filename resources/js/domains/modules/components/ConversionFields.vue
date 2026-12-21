<script setup lang="ts">
import type { ConversionItem, ConversionValues } from '@/domains/modules/types/form';

// SK only: counts of the conversion appliances of the customer's project (kompor, water heater, ...),
// printed on the BA with {{konversi.kode}}. Empty = not filled. Edits `values` in place.

defineProps<{
    items: ConversionItem[];
    values: ConversionValues;
    disabled?: boolean;
}>();
</script>

<template>
    <div class="grid grid-cols-1 gap-x-4 gap-y-5 md:grid-cols-2 lg:grid-cols-3">
        <v-text-field
            v-for="item in items"
            :key="item.kode"
            v-model="values[item.kode]"
            type="number"
            :label="`${item.nama} (${item.satuan})`"
            step="1"
            min="0"
            max="100"
            placeholder="Kosong = tidak ada"
            persistent-placeholder
            :disabled="disabled"
        />
    </div>
</template>
