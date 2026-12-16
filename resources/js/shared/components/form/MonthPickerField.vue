<script setup lang="ts">
import { mdiCalendarMonth, mdiChevronLeft, mdiChevronRight } from '@mdi/js';
import { computed, ref, watch } from 'vue';

// Month + year picker in a menu, opened from a readonly text field (same look as DatePickerField).
// v-model is 'YYYY-MM' (PHP 'Y-m'), '' when empty; the field shows "Desember 2026".

const props = withDefaults(defineProps<{ label?: string; errorMessages?: string | string[]; disabled?: boolean; clearable?: boolean }>(), {
    disabled: false,
    clearable: true,
});

const model = defineModel<string | null>({ default: '' });

const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const menu = ref(false);
const parsed = computed(() => {
    const match = model.value?.match(/^(\d{4})-(0[1-9]|1[0-2])$/);
    return match ? { year: Number(match[1]), month: Number(match[2]) } : null;
});
const year = ref(new Date().getFullYear());

// The menu opens on the year of the value (or this year).
watch(menu, (open) => {
    if (open) year.value = parsed.value?.year ?? new Date().getFullYear();
});

const displayValue = computed(() => (parsed.value ? `${MONTHS[parsed.value.month - 1]} ${parsed.value.year}` : ''));

function pick(month: number): void {
    model.value = `${year.value}-${String(month).padStart(2, '0')}`;
    menu.value = false;
}

const isPicked = (month: number) => parsed.value?.year === year.value && parsed.value.month === month;
</script>

<template>
    <v-menu v-model="menu" :close-on-content-click="false" :disabled="props.disabled" location="bottom start" min-width="auto">
        <template #activator="{ props: activator }">
            <v-text-field
                v-bind="activator"
                :model-value="displayValue"
                :label="label"
                :error-messages="errorMessages"
                :clearable="clearable"
                :disabled="disabled"
                :prepend-inner-icon="mdiCalendarMonth"
                readonly
                @click:clear="model = ''"
            />
        </template>

        <v-card min-width="280">
            <div class="flex items-center justify-between px-2 pt-2">
                <v-btn :icon="mdiChevronLeft" variant="text" size="small" title="Tahun sebelumnya" @click="year--" />
                <span class="font-semibold">{{ year }}</span>
                <v-btn :icon="mdiChevronRight" variant="text" size="small" title="Tahun berikutnya" @click="year++" />
            </div>
            <div class="grid grid-cols-3 gap-1 p-2">
                <v-btn
                    v-for="(name, index) in MONTHS"
                    :key="name"
                    :color="isPicked(index + 1) ? 'primary' : undefined"
                    :variant="isPicked(index + 1) ? 'flat' : 'text'"
                    size="small"
                    @click="pick(index + 1)"
                >
                    {{ name.slice(0, 3) }}
                </v-btn>
            </div>
        </v-card>
    </v-menu>
</template>
