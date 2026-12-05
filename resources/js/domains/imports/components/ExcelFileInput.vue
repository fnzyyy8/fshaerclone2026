<script setup lang="ts">
// File picker for .xlsx/.xls/.csv imports (v-model = the chosen File).

withDefaults(defineProps<{ invalid?: boolean }>(), { invalid: false });

const model = defineModel<File | null>({ required: true });

function pick(event: Event): void {
    model.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}
</script>

<template>
    <input
        type="file"
        accept=".xlsx,.xls,.csv"
        class="w-full rounded-lg border px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-aergas-light-blue file:px-3 file:py-1 file:text-aergas-navy"
        :class="invalid ? 'border-red-500' : 'border-gray-300'"
        @change="pick"
    />
</template>
