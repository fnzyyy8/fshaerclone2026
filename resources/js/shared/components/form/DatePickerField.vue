<script setup lang="ts">
import { mdiCalendar } from '@mdi/js';
import { computed, ref, watch } from 'vue';

// Vuetify date picker in a menu, opened from a readonly text field. Replaces the
// browser's own <input type="date"> / type="datetime-local".
// v-model is the same string those inputs sent to the backend:
//   - date only:  'YYYY-MM-DD'        (PHP 'Y-m-d')
//   - with-time:  'YYYY-MM-DDTHH:mm'  (PHP 'Y-m-d\TH:i')
// An empty field is ''. The field shows the value in Indonesian (12 Desember 2026, 14:30).

const props = withDefaults(
    defineProps<{
        label?: string;
        errorMessages?: string | string[];
        clearable?: boolean;
        disabled?: boolean;
        hint?: string;
        persistentHint?: boolean;
        // Earliest / latest selectable day, 'YYYY-MM-DD' (a 'YYYY-MM-DDTHH:mm' value is cut to its day).
        min?: string;
        max?: string;
        // Adds a 24-hour time picker; the value then carries the time ('YYYY-MM-DDTHH:mm').
        withTime?: boolean;
    }>(),
    { clearable: false, disabled: false, persistentHint: false, withTime: false },
);

const model = defineModel<string | null>({ default: '' });

const menu = ref(false);
const datePart = ref<string | null>(null);
const timePart = ref<string | null>(null);

watch(
    model,
    (value) => {
        datePart.value = value ? value.slice(0, 10) : null;
        timePart.value = value && props.withTime ? value.slice(11, 16) || null : null;
    },
    { immediate: true },
);

const pad = (n: number) => String(n).padStart(2, '0');

// 'YYYY-MM-DD' as a local-midnight Date. new Date('YYYY-MM-DD') would be UTC midnight.
function toDate(value: string | null | undefined): Date | null {
    const match = value?.match(/^(\d{4})-(\d{2})-(\d{2})/);
    return match ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])) : null;
}

const toYmd = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

const pickerDate = computed(() => toDate(datePart.value));
const minDate = computed(() => toDate(props.min) ?? undefined);
const maxDate = computed(() => toDate(props.max) ?? undefined);

function emitValue() {
    if (!datePart.value) {
        model.value = '';
        return;
    }
    model.value = props.withTime ? `${datePart.value}T${timePart.value ?? '00:00'}` : datePart.value;
}

function onPickDate(value: unknown) {
    if (!(value instanceof Date)) return;
    datePart.value = toYmd(value);
    emitValue();
    // Date only: one click is the whole choice. With time, keep the menu open for the time.
    if (!props.withTime) menu.value = false;
}

function onPickTime(value: string | null) {
    timePart.value = value;
    emitValue();
}

function onClear() {
    datePart.value = null;
    timePart.value = null;
    model.value = '';
}

// "Hari ini": shown only when today is selectable (inside min / max).
const today = toYmd(new Date());
const canPickToday = computed(() => (!props.min || today >= props.min.slice(0, 10)) && (!props.max || today <= props.max.slice(0, 10)));

function onToday() {
    onPickDate(toDate(today));
}

function onClearFromMenu() {
    onClear();
    menu.value = false;
}

const displayValue = computed(() => {
    const date = pickerDate.value;
    if (!date) return '';
    const day = date.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    return props.withTime ? `${day}, ${timePart.value ?? '00:00'}` : day;
});
</script>

<template>
    <!-- width="auto": the menu is as wide as the calendar, not as the field (no empty white area). -->
    <v-menu
        v-model="menu"
        :close-on-content-click="false"
        :disabled="disabled"
        location="bottom start"
        offset="4"
        width="auto"
        min-width="0"
    >
        <template #activator="{ props: activator }">
            <v-text-field
                v-bind="activator"
                :model-value="displayValue"
                :label="label"
                :error-messages="errorMessages"
                :clearable="clearable"
                :disabled="disabled"
                :hint="hint"
                :persistent-hint="persistentHint"
                :prepend-inner-icon="mdiCalendar"
                readonly
                @click:clear="onClear"
            />
        </template>

        <v-locale-provider locale="id">
            <v-card rounded="lg" elevation="8" class="date-picker-card">
                <div class="flex flex-col sm:flex-row">
                    <!-- No big blue header: the chosen day already shows in the field. -->
                    <v-date-picker
                        :model-value="pickerDate"
                        :min="minDate"
                        :max="maxDate"
                        color="primary"
                        hide-header
                        show-adjacent-months
                        @update:model-value="onPickDate"
                    />
                    <v-time-picker
                        v-if="withTime"
                        :model-value="timePart"
                        :disabled="!datePart"
                        format="24hr"
                        color="primary"
                        hide-header
                        @update:model-value="onPickTime"
                    />
                </div>
                <v-divider />
                <v-card-actions class="px-3 py-2">
                    <v-btn v-if="canPickToday" color="primary" variant="text" size="small" @click="onToday">Hari ini</v-btn>
                    <v-btn v-if="clearable && datePart" color="neutral" variant="text" size="small" @click="onClearFromMenu">Hapus</v-btn>
                    <v-spacer />
                    <v-btn v-if="withTime" color="primary" variant="flat" size="small" @click="menu = false">Selesai</v-btn>
                </v-card-actions>
            </v-card>
        </v-locale-provider>
    </v-menu>
</template>

<style scoped>
/* The calendar sits on the card: no second background or shadow of its own. */
.date-picker-card :deep(.v-picker) {
    background: transparent;
    box-shadow: none;
}
</style>
