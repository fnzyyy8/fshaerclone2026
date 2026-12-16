<script setup lang="ts">
import type { OfficerTask } from '@/domains/tasks/types/task';

// One row of the signature table (tasks/pages/Index.vue, TASK_GRID columns): checkbox
// (pending) or tick (signed), document, customer, customer signature, and the actions.
// On small screens the cells stack.

const props = defineProps<{ task: OfficerTask; canRevoke: boolean; revoking: boolean }>();
defineEmits<{ preview: []; revoke: [] }>();

const selected = defineModel<number[]>('selected', { required: true });

const place = props.task.alamat + (props.task.kelurahan && props.task.kelurahan !== '-' ? `, ${props.task.kelurahan}` : '');
</script>

<template>
    <div
        class="grid grid-cols-[2rem_minmax(0,1fr)] items-start gap-x-3 gap-y-2 px-4 py-3.5 transition-colors sm:px-5 lg:grid-cols-[2rem_minmax(0,0.9fr)_minmax(0,1.4fr)_minmax(0,0.9fr)_auto] lg:items-center"
        :class="!task.officer_signed && selected.includes(task.id) ? 'bg-sky-50/50 hover:bg-sky-50/80' : 'hover:bg-gray-50/70'"
    >
        <!-- Select / signed -->
        <div class="row-span-4 flex h-6 w-8 items-center justify-center lg:row-span-1">
            <input
                v-if="!task.officer_signed && task.officer_has_signature"
                v-model="selected"
                type="checkbox"
                :value="task.id"
                class="h-4 w-4 cursor-pointer rounded border-gray-300 accent-aergas-navy"
                :aria-label="`Pilih ${task.ba_short_label} ${task.nama_pelanggan}`"
            />
            <div v-else-if="task.officer_signed" class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                <i class="fas fa-check text-xs"></i>
            </div>
            <i v-else class="fas fa-exclamation-triangle text-amber-500" title="Petugas belum punya tanda tangan"></i>
        </div>

        <!-- Dokumen -->
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="inline-flex items-center rounded-md bg-aergas-navy/10 px-2 py-0.5 text-xs font-bold text-aergas-navy">{{ task.ba_short_label }}</span>
                <span
                    class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold"
                    :class="task.function_label === 'Dibuat oleh' ? 'bg-purple-100 text-purple-800' : 'bg-teal-100 text-teal-800'"
                >
                    <i class="fas fa-user-tag text-[10px]"></i>{{ task.function_label }}
                </span>
            </div>
            <div class="mt-1 truncate text-xs text-gray-500" :title="task.ba_label">{{ task.ba_label }}</div>
            <div class="mt-0.5 truncate text-xs" :class="task.officer_has_signature || task.officer_signed ? 'text-gray-600' : 'font-medium text-amber-700'">
                <i class="fas fa-user-tie mr-1"></i>Petugas: {{ task.officer_name }}<span v-if="!task.officer_signed && task.officer_note"> ({{ task.officer_note }})</span
                ><span v-else-if="!task.officer_signed && !task.officer_has_signature"> (belum punya TTD)</span>
            </div>
        </div>

        <!-- Pelanggan -->
        <div class="min-w-0 lg:col-start-3">
            <div class="truncate text-sm font-semibold text-gray-900">{{ task.nama_pelanggan }}</div>
            <div class="mt-0.5 flex min-w-0 items-center gap-2 text-xs text-gray-500">
                <span class="shrink-0 font-mono">{{ task.reff_id_pelanggan }}</span>
                <span class="truncate" :title="place"><i class="fas fa-map-marker-alt mr-1 text-gray-400"></i>{{ place }}</span>
            </div>
        </div>

        <!-- Tanda tangan -->
        <div class="text-xs text-gray-600">
            <div><span class="text-gray-500 lg:hidden">TTD Pelanggan: </span><i class="fas fa-user-check mr-1 text-emerald-500"></i>{{ task.customer_signed_at_formatted || '-' }}</div>
            <div v-if="task.officer_signed" class="mt-0.5 font-medium text-emerald-700">
                <i class="fas fa-signature mr-1"></i>{{ task.officer_signer_name || 'Petugas' }}: {{ task.officer_signed_at_formatted }}
            </div>
        </div>

        <!-- Aksi -->
        <div class="flex flex-wrap items-center gap-2 lg:justify-end">
            <v-btn v-if="canRevoke && task.officer_signed" :loading="revoking" size="small" color="error" variant="text" @click="$emit('revoke')">
                <i class="fas fa-ban mr-1.5"></i>Batalkan TTD
            </v-btn>
            <v-btn size="small" color="primary" variant="tonal" @click="$emit('preview')">
                <i class="fas fa-eye mr-1.5"></i>Preview
            </v-btn>
        </div>
    </div>
</template>
