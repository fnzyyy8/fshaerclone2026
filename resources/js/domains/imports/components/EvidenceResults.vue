<script setup lang="ts">
import { computed } from 'vue';
import ImportSummaryCards from '@/domains/imports/components/ImportSummaryCards.vue';
import ResultSection from '@/domains/imports/components/ResultSection.vue';
import type { EvidenceDetail, EvidenceResults } from '@/domains/imports/types/import';

// Result tables of the Evidence import.

const props = defineProps<{ results: EvidenceResults }>();

const summary = computed(() => [
    { label: 'Berhasil', value: props.results.success ?? 0, color: 'green' as const },
    { label: 'Diskip', value: props.results.skipped ?? 0, color: 'yellow' as const },
    { label: 'Gagal', value: props.results.failed?.length ?? 0, color: 'red' as const },
]);

const statusBadge: Record<string, [string, string]> = {
    uploaded: ['Uploaded', 'bg-green-200 text-green-800'],
    force_updated: ['Force Updated', 'bg-orange-200 text-orange-800'],
    validated: ['Validated', 'bg-blue-200 text-blue-800'],
};

function badge(detail: EvidenceDetail): [string, string] {
    return statusBadge[detail.status] ?? ['Skipped', 'bg-yellow-200 text-yellow-800'];
}

function rowClass(detail: EvidenceDetail): string {
    if (detail.status === 'uploaded' || detail.status === 'force_updated') return 'bg-green-50';
    return detail.status === 'skipped' ? 'bg-yellow-50' : 'bg-blue-50';
}

const reportUrl = computed(() => (props.results.report_path ? `/imports/report?path=${encodeURIComponent(props.results.report_path)}` : null));
</script>

<template>
    <section class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-xs">
        <h2 class="text-xl font-semibold"><i class="fas fa-chart-bar mr-2 text-blue-600"></i>Hasil Import Evidence</h2>
        <ImportSummaryCards :items="summary" />

        <ResultSection v-if="results.details?.length" title="Detail Upload" :count="results.details.length" icon="list" color="blue" open>
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="sticky top-0 bg-gray-50 text-left">
                    <tr><th class="px-3 py-2">Row</th><th class="px-3 py-2">Reff ID</th><th class="px-3 py-2">Nama File</th><th class="px-3 py-2">File di Drive</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Pesan</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    <tr v-for="detail in results.details" :key="`${detail.row}-${detail.reff_id}`" :class="rowClass(detail)">
                        <td class="px-3 py-2 font-bold">{{ detail.row }}</td>
                        <td class="px-3 py-2 font-mono">{{ detail.reff_id }}</td>
                        <td class="px-3 py-2">{{ detail.nama_file || '-' }}</td>
                        <td class="px-3 py-2">
                            <span v-if="detail.file_found === true" class="rounded-sm bg-green-100 px-2 py-1 text-green-800"><i class="fas fa-check-circle mr-1"></i>{{ detail.drive_filename || 'Found' }}</span>
                            <span v-else-if="detail.file_found === false" class="rounded-sm bg-red-100 px-2 py-1 text-red-800"><i class="fas fa-times-circle mr-1"></i>Not Found</span>
                            <span v-else class="text-gray-400">-</span>
                        </td>
                        <td class="px-3 py-2"><span class="rounded-sm px-2 py-1" :class="badge(detail)[1]">{{ badge(detail)[0] }}</span></td>
                        <td class="px-3 py-2">
                            {{ detail.message }}
                            <span v-if="detail.module_data_created" class="ml-2 rounded-sm bg-blue-100 px-2 py-0.5 text-blue-700">{{ detail.module || 'Module' }} Data Auto-Created</span>
                            <span v-if="detail.will_replace" class="ml-2 rounded-sm bg-orange-100 px-2 py-0.5 text-orange-700">Will Replace Existing</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </ResultSection>

        <ResultSection v-if="results.failed?.length" title="Data Gagal" :count="results.failed.length" icon="exclamation-triangle" color="red" open>
            <table class="min-w-full divide-y divide-red-200">
                <thead class="sticky top-0 bg-red-50 text-left"><tr><th class="px-3 py-2">Row</th><th class="px-3 py-2">Reff ID</th><th class="px-3 py-2">Error</th></tr></thead>
                <tbody class="divide-y divide-red-100">
                    <tr v-for="failure in results.failed" :key="failure.row" class="bg-red-50">
                        <td class="px-3 py-2 font-bold">{{ failure.row }}</td>
                        <td class="px-3 py-2 font-mono">{{ failure.data?.reff_id ?? '-' }}</td>
                        <td class="px-3 py-2 text-red-700"><ul class="ml-4 list-disc"><li v-for="error in failure.errors" :key="error">{{ error }}</li></ul></td>
                    </tr>
                </tbody>
            </table>
        </ResultSection>

        <a v-if="reportUrl" :href="reportUrl" class="inline-flex items-center gap-2 rounded-lg bg-gray-600 px-4 py-2 text-sm text-white hover:bg-gray-700">
            <i class="fas fa-download"></i>Download Full Report (JSON)
        </a>
    </section>
</template>
