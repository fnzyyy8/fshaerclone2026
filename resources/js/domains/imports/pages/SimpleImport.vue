<script setup lang="ts">
import { Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import ExcelFileInput from '@/domains/imports/components/ExcelFileInput.vue';
import ImportSummaryCards from '@/domains/imports/components/ImportSummaryCards.vue';
import type { SummaryItem } from '@/domains/imports/types/import';
import CheckboxInput from '@/shared/components/form/CheckboxInput.vue';
import FormField from '@/shared/components/form/FormField.vue';
import SelectInput from '@/shared/components/form/SelectInput.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';

// /imports/calon-pelanggan and /imports/coordinates — were
// resources/views/imports/calon-pelanggan.blade.php and coordinates.blade.php.
// The import redirects back; the counts arrive as `results`.

const props = defineProps<{
    title: string;
    templateUrl: string;
    importUrl: string;
    results: SummaryItem[] | null;
    reportUrl: string | null;
}>();

setLayoutProps({ title: props.title });

const form = useForm({ file: null as File | null, mode: 'dry-run', save_report: false });

const modes = [
    { value: 'dry-run', label: 'Dry-run (validasi saja)' },
    { value: 'commit', label: 'Commit (simpan ke database)' },
];

function submit(): void {
    form.transform((data) => ({ ...data, save_report: data.save_report ? 1 : 0 })).post(props.importUrl, {
        forceFormData: true,
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto max-w-3xl space-y-6">
        <PageHeader :title="title">
            <template #actions>
                <a :href="templateUrl" class="inline-flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">
                    <i class="fas fa-download"></i><span>Download Template</span>
                </a>
            </template>
        </PageHeader>

        <form class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-xs" @submit.prevent="submit">
            <FormField label="File (.xlsx/.csv)" required :error="form.errors.file">
                <ExcelFileInput v-model="form.file" required :invalid="!!form.errors.file" />
            </FormField>
            <FormField label="Mode" :error="form.errors.mode">
                <SelectInput v-model="form.mode" :options="modes" />
            </FormField>
            <CheckboxInput v-model="form.save_report" label="Simpan report JSON" />
            <button
                type="submit"
                :disabled="form.processing || !form.file"
                class="inline-flex items-center rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
            >
                <i class="fas mr-2" :class="form.processing ? 'fa-spinner animate-spin' : 'fa-upload'"></i>
                {{ form.processing ? 'Memproses...' : 'Proses' }}
            </button>
        </form>

        <section v-if="results" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-xs">
            <h2 class="text-lg font-semibold text-gray-900">Hasil</h2>
            <ImportSummaryCards :items="results" />
            <a v-if="reportUrl" :href="reportUrl" class="inline-flex items-center gap-2 rounded-lg bg-gray-100 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-200">
                <i class="fas fa-download"></i>Download Report
            </a>
        </section>
    </div>
</template>
