<script setup lang="ts">
import { computed } from 'vue';
import ImportSummaryCards from '@/domains/imports/components/ImportSummaryCards.vue';
import ResultSection from '@/domains/imports/components/ResultSection.vue';
import type { BulkSummary } from '@/domains/imports/types/import';

// Tables of a bulk customer import: what will change (preview) or what changed (commit).

const props = defineProps<{ summary: BulkSummary; preview: boolean }>();

const cards = computed(() => [
    { label: 'Total Baris', value: props.summary.total_rows ?? 0, color: 'blue' as const },
    { label: props.preview ? 'Akan Diupdate' : 'Berhasil Update', value: props.summary.updated ?? 0, color: 'green' as const },
    { label: props.preview ? 'Akan Dilewati' : 'Dilewati', value: props.summary.skipped ?? 0, color: 'yellow' as const },
    { label: 'Tidak Ditemukan', value: props.summary.not_found_count ?? 0, color: 'red' as const },
]);

const changed = computed(() => (props.summary.updated_details ?? []).filter((d) => d.field_count > 0));
const skipped = computed(() => (props.summary.updated_details ?? []).filter((d) => (d.skipped_count ?? 0) > 0));

const th = 'border border-gray-200 bg-gray-50 px-2 py-2 text-left font-semibold whitespace-nowrap';
const td = 'border border-gray-200 px-2 py-2 align-top';
</script>

<template>
    <div class="space-y-4">
        <ImportSummaryCards :items="cards" />

        <div
            v-if="preview"
            class="rounded-lg border-2 p-3 text-sm"
            :class="summary.force_update ? 'border-orange-400 bg-orange-50 text-orange-900' : 'border-blue-400 bg-blue-50 text-blue-900'"
        >
            <i class="fas mr-2" :class="summary.force_update ? 'fa-exclamation-triangle' : 'fa-shield-alt'"></i>
            <strong>Mode Update: {{ summary.force_update ? 'Force Update (Timpa Semua)' : 'Update Hanya Field Kosong' }}</strong>
        </div>

        <ResultSection v-if="changed.length" :title="preview ? 'Data yang Akan Diupdate' : 'Data Berhasil Diupdate'" :count="changed.length" icon="check-circle" color="green" open>
            <table class="min-w-full border-collapse">
                <thead class="sticky top-0"><tr><th :class="th">Baris</th><th :class="th">Reff ID</th><th :class="th">Nama Pelanggan</th><th :class="th">Perubahan</th><th :class="th">Field</th></tr></thead>
                <tbody>
                    <tr v-for="d in changed" :key="d.row">
                        <td :class="td">{{ d.row }}</td>
                        <td :class="[td, 'font-mono']">{{ d.reff_id }}</td>
                        <td :class="td">{{ d.nama_pelanggan }}</td>
                        <td :class="td">
                            <template v-if="d.changes">
                                <div v-for="(change, field) in d.changes" :key="field">
                                    <span class="font-semibold text-gray-700">{{ field }}:</span>
                                    <span class="text-red-600 line-through">{{ change.old || '(kosong)' }}</span> →
                                    <span class="font-semibold text-green-600">{{ change.new }}</span>
                                </div>
                            </template>
                            <template v-else>{{ d.updated_fields }}</template>
                        </td>
                        <td :class="[td, 'text-center']">{{ d.field_count }}</td>
                    </tr>
                </tbody>
            </table>
        </ResultSection>

        <ResultSection v-if="preview && skipped.length" title="Data yang Di-skip" :count="skipped.length" icon="ban" color="orange">
            <table class="min-w-full border-collapse">
                <thead class="sticky top-0"><tr><th :class="th">Baris</th><th :class="th">Reff ID</th><th :class="th">Nama Pelanggan</th><th :class="th">Field yang Di-skip</th></tr></thead>
                <tbody>
                    <tr v-for="d in skipped" :key="d.row" :class="d.all_skipped ? 'bg-yellow-50' : ''">
                        <td :class="td">{{ d.row }}</td>
                        <td :class="[td, 'font-mono']">{{ d.reff_id }}</td>
                        <td :class="td">{{ d.nama_pelanggan }}</td>
                        <td :class="td">
                            <div v-if="d.all_skipped" class="mb-1 text-yellow-700 italic">Semua field di-skip, aktifkan Force Update</div>
                            <div v-for="s in d.skipped_fields ?? []" :key="s.field">
                                <span class="font-semibold">{{ s.field }}:</span> DB <strong>{{ s.existing_value }}</strong>, Excel
                                <span class="text-orange-600 line-through">{{ s.excel_value }}</span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </ResultSection>

        <ResultSection v-if="summary.not_found_reff_ids?.length" title="Reff ID Tidak Ditemukan" :count="summary.not_found_reff_ids.length" icon="exclamation-circle" color="red">
            <table class="min-w-full border-collapse">
                <thead class="sticky top-0"><tr><th :class="th">Baris</th><th :class="th">Reff ID</th><th :class="th">Alasan</th></tr></thead>
                <tbody>
                    <tr v-for="item in summary.not_found_reff_ids" :key="item.row">
                        <td :class="td">{{ item.row }}</td><td :class="[td, 'font-mono text-red-700']">{{ item.reff_id }}</td><td :class="td">{{ item.reason }}</td>
                    </tr>
                </tbody>
            </table>
        </ResultSection>

        <ResultSection v-if="!preview && summary.missing_reff_ids?.length" title="Baris dengan Reff ID Kosong" :count="summary.missing_reff_ids.length" icon="times-circle" color="orange">
            <table class="min-w-full border-collapse">
                <tbody>
                    <tr v-for="item in summary.missing_reff_ids" :key="item.row"><td :class="td">Baris {{ item.row }}</td><td :class="td">{{ item.reason }}</td></tr>
                </tbody>
            </table>
        </ResultSection>

        <ResultSection v-if="!preview && summary.errors?.length" title="Semua Error/Warning" :count="summary.errors.length" icon="exclamation-triangle" color="yellow">
            <ul class="space-y-1 bg-yellow-50 p-3 text-yellow-800">
                <li v-for="(error, i) in summary.errors" :key="i">{{ error }}</li>
            </ul>
        </ResultSection>
    </div>
</template>
