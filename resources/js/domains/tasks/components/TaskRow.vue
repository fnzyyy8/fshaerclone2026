<script setup lang="ts">
import type { OfficerTask } from '@/domains/tasks/types/task';

// One document of the task list: checkbox (pending) or tick (signed), labels,
// customer, and the Preview / Batalkan TTD buttons.

const props = defineProps<{ task: OfficerTask; canRevoke: boolean; revoking: boolean }>();
defineEmits<{ preview: []; revoke: [] }>();

const selected = defineModel<number[]>('selected', { required: true });

const place = props.task.alamat + (props.task.kelurahan && props.task.kelurahan !== '-' ? `, ${props.task.kelurahan}` : '');
</script>

<template>
    <div
        class="flex flex-col gap-4 p-4 transition-colors sm:flex-row sm:items-center sm:p-5"
        :class="!task.officer_signed && selected.includes(task.id) ? 'bg-sky-50/40 hover:bg-sky-50/70' : 'hover:bg-gray-50/70'"
    >
        <div class="flex min-w-0 flex-1 items-start gap-3">
            <input
                v-if="!task.officer_signed"
                v-model="selected"
                type="checkbox"
                :value="task.id"
                class="mt-1 h-4 w-4 shrink-0 cursor-pointer rounded-sm accent-[#049BD5]"
                :aria-label="`Pilih ${task.ba_short_label} ${task.nama_pelanggan}`"
            />
            <div v-else class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                <i class="fas fa-check text-xs"></i>
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-full bg-aergas-navy/10 px-2.5 py-0.5 text-xs font-bold text-aergas-navy">{{ task.ba_short_label }}</span>
                    <span
                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                        :class="task.function_label === 'Dibuat oleh' ? 'bg-purple-100 text-purple-800' : 'bg-teal-100 text-teal-800'"
                    >
                        <i class="fas fa-user-tag text-[10px]"></i>{{ task.function_label }}
                    </span>
                    <span class="font-mono text-xs text-gray-500">Reff: {{ task.reff_id_pelanggan }}</span>
                </div>
                <div class="mt-1.5 flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                    <h3 class="truncate text-sm font-semibold text-gray-900 sm:text-base">{{ task.nama_pelanggan }}</h3>
                    <span class="truncate text-xs text-gray-500">{{ task.ba_label }}</span>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                    <span><i class="fas fa-map-marker-alt mr-1 text-gray-400"></i>{{ place }}</span>
                    <span>
                        <i class="fas fa-user-check mr-1 text-emerald-500"></i>TTD Pelanggan:
                        <strong class="text-gray-700">{{ task.customer_signed_at_formatted || '-' }}</strong>
                    </span>
                    <span v-if="task.officer_signed" class="font-medium text-emerald-700">
                        <i class="fas fa-signature mr-1"></i>Ditandatangani: {{ task.officer_signed_at_formatted }}
                    </span>
                </div>
            </div>
        </div>

        <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 pl-7 sm:pl-0">
            <button
                v-if="canRevoke && task.officer_signed"
                type="button"
                :disabled="revoking"
                class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-white px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-50 disabled:opacity-50"
                @click="$emit('revoke')"
            >
                <i class="fas" :class="revoking ? 'fa-spinner fa-spin' : 'fa-ban'"></i><span>Batalkan TTD</span>
            </button>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-lg border border-aergas-navy/30 bg-white px-3.5 py-2 text-xs font-semibold text-aergas-navy hover:bg-aergas-light-blue"
                @click="$emit('preview')"
            >
                <i class="fas fa-eye"></i><span>Preview Dokumen</span>
            </button>
        </div>
    </div>
</template>
