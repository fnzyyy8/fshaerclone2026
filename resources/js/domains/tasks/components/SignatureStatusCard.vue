<script setup lang="ts">
import { computed } from 'vue';
import type { OfficerOption, OfficerSignature } from '@/domains/tasks/types/task';

// The signatures that go on the listed documents: each module officer's My Profile signature.
// A super admin (options) may pick one officer for them instead, themselves included.

const props = withDefaults(defineProps<{ officers: OfficerSignature[]; options?: OfficerOption[] }>(), { options: () => [] });
const officerId = defineModel<number | null>('officerId', { default: null });

// 0 stands for "each module's officer": a null item value would read as "nothing selected".
const choice = computed({
    get: () => officerId.value ?? 0,
    set: (value: number) => (officerId.value = value === 0 ? null : value),
});
const items = computed(() => [
    { value: 0, title: 'Petugas modul masing-masing' },
    ...props.options.map((o) => ({ value: o.id, title: o.is_self ? `${o.name} (Saya sendiri)` : o.name })),
]);

const chosen = computed(() => props.options.find((o) => o.id === officerId.value) ?? null);
const cards = computed<OfficerSignature[]>(() => (chosen.value ? [chosen.value] : props.officers));
</script>

<template>
    <div v-if="options.length || officers.length" class="flex shrink-0 flex-col gap-2 lg:max-w-md">
        <v-select
            v-if="options.length"
            v-model="choice"
            :items="items"
            label="Tanda tangan yang dibubuhkan"
            density="compact"
            variant="outlined"
            hide-details
            class="min-w-64"
        />
        <div class="flex flex-wrap gap-2">
            <div
                v-for="officer in cards"
                :key="officer.id"
                class="flex items-center gap-3 rounded-xl border p-2.5"
                :class="officer.signature ? 'border-emerald-200 bg-emerald-50/50' : 'border-amber-200 bg-amber-50'"
            >
                <div v-if="officer.signature" class="flex h-11 w-24 items-center justify-center overflow-hidden rounded-lg border bg-white p-1">
                    <img :src="officer.signature" :alt="`Tanda tangan ${officer.name}`" class="max-h-9 max-w-full object-contain" />
                </div>
                <i v-else class="fas fa-exclamation-triangle px-1 text-lg text-amber-600"></i>
                <div class="text-xs">
                    <div class="font-semibold text-gray-900">{{ officer.name }}</div>
                    <div v-if="officer.signature" class="mt-0.5 font-medium text-emerald-700"><i class="fas fa-check-circle mr-1"></i>Tanda tangan siap</div>
                    <div v-else class="mt-0.5 font-medium text-amber-800">Belum punya tanda tangan</div>
                </div>
            </div>
        </div>
    </div>
</template>
