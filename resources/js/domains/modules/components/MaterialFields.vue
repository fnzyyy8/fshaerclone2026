<script setup lang="ts">
import type { MaterialField, MaterialValues } from '@/domains/modules/types/form';

// Material number inputs of an SK / SR form (InputModuleRegistry FORMS materials),
// filled by hand or from the isometric drawing. Edits `values` in place.

defineProps<{
    materials: MaterialField[];
    values: MaterialValues;
    disabled?: boolean;
}>();
</script>

<template>
    <div class="grid grid-cols-1 gap-x-4 gap-y-5 md:grid-cols-2 lg:grid-cols-3">
        <v-text-field
            v-for="m in materials"
            :key="m.field"
            v-model="values[m.field]"
            type="number"
            :label="m.required ? `${m.label} *` : m.label"
            :step="m.unit === 'meter' ? '0.01' : '1'"
            :min="m.min ?? 0"
            :max="m.max"
            :placeholder="m.unit === 'meter' ? '0.00' : m.min ? 'contoh: 2' : '0'"
            :hint="m.hint"
            :persistent-hint="!!m.hint"
            :disabled="disabled"
            :class="m.wide ? 'md:col-span-2 lg:col-span-3' : undefined"
        />
    </div>
</template>
