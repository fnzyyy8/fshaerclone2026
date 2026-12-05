<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { computed } from 'vue';
import EvidenceGuide from '@/domains/imports/components/EvidenceGuide.vue';
import EvidenceResults from '@/domains/imports/components/EvidenceResults.vue';
import ExcelFileInput from '@/domains/imports/components/ExcelFileInput.vue';
import ImportProgressModal from '@/domains/imports/components/ImportProgressModal.vue';
import { useEvidenceImport } from '@/domains/imports/composables/useEvidenceImport';
import { evidenceModules } from '@/domains/imports/utils/evidence-types';
import CheckboxInput from '@/shared/components/form/CheckboxInput.vue';
import FormField from '@/shared/components/form/FormField.vue';
import SelectInput from '@/shared/components/form/SelectInput.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';

// /imports/evidence — was resources/views/imports/evidence-import.blade.php.

const props = defineProps<{ templateUrl: string; importUrl: string }>();

setLayoutProps({ title: 'Import Evidence' });

const { form, errors, progress, results, typeOptions, stepLabel, submit } = useEvidenceImport(props.importUrl);

const modes = [
    { value: 'dry-run', label: '🔍 Dry-run (Validasi saja, tidak upload)' },
    { value: 'commit', label: '✅ Commit (Upload ke database)' },
];

const counts = computed(() =>
    results.value ? { success: results.value.success ?? 0, skipped: results.value.skipped ?? 0, failed: results.value.failed?.length ?? 0 } : null,
);
</script>

<template>
    <Head title="Import Evidence" />

    <div class="mx-auto max-w-4xl space-y-6">
        <PageHeader title="Import Evidence (SK/SR/Gas In)">
            <template #actions>
                <a :href="templateUrl" class="inline-flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">
                    <i class="fas fa-download"></i><span>Download Template Excel</span>
                </a>
            </template>
        </PageHeader>

        <EvidenceGuide />

        <form class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-xs" @submit.prevent="submit">
            <FormField label="File Excel (.xlsx/.csv)" required :error="errors.file">
                <ExcelFileInput v-model="form.file" required :invalid="!!errors.file" />
            </FormField>
            <FormField label="Link Folder Google Drive" required hint="Link folder Google Drive yang berisi semua foto evidence" :error="errors.drive_folder_link">
                <TextInput v-model="form.drive_folder_link" required class="font-mono" placeholder="https://drive.google.com/drive/folders/1Abc123XyZ..." />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Module" required :error="errors.module">
                    <SelectInput v-model="form.module" :options="evidenceModules" required />
                </FormField>
                <FormField label="Tipe Evidence" required :error="errors.evidence_type">
                    <SelectInput v-model="form.evidence_type" :options="typeOptions" placeholder="Pilih Tipe Evidence" required />
                </FormField>
                <FormField label="Mode Import" :error="errors.mode">
                    <SelectInput v-model="form.mode" :options="modes" />
                </FormField>
                <FormField label="Baris Header" hint="Biasanya baris 1" :error="errors.heading_row">
                    <TextInput v-model.number="form.heading_row" type="number" min="1" class="w-32" />
                </FormField>
            </div>

            <div class="rounded-lg border border-yellow-200 bg-yellow-50 p-4 text-sm">
                <CheckboxInput v-model="form.force_update" label="Force Update (Timpa Evidence yang Sudah Ada)" />
                <p class="mt-1 ml-6 text-yellow-800">
                    Evidence yang sudah ada <strong>diganti</strong> dan status approval <strong>di-reset ke "Tracer Pending"</strong> untuk di-review ulang.
                </p>
            </div>
            <CheckboxInput v-model="form.save_report" label="Simpan report detail (JSON)" />

            <div class="flex gap-3 pt-2">
                <button
                    type="submit"
                    :disabled="progress.running || !form.file"
                    class="inline-flex items-center rounded-lg bg-blue-600 px-6 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
                >
                    <i class="fas fa-upload mr-2"></i>Proses Import
                </button>
                <a href="/dashboard" class="rounded-lg bg-gray-200 px-6 py-2 text-sm text-gray-700 hover:bg-gray-300">Batal</a>
            </div>
        </form>

        <EvidenceResults v-if="results && !progress.open" :results="results" />
    </div>

    <ImportProgressModal
        v-model:open="progress.open"
        :running="progress.running"
        :percent="progress.percent"
        :step="stepLabel"
        :mode="form.mode"
        :error="progress.error"
        :counts="counts"
    />
</template>
