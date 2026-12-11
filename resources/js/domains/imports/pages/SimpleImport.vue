<script setup lang="ts">
import { mdiDownload, mdiUpload } from '@mdi/js';
import { Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import ImportSummaryCards from '@/domains/imports/components/ImportSummaryCards.vue';
import type { SummaryItem } from '@/domains/imports/types/import';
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
                <v-btn :href="templateUrl" color="success" variant="flat" :prepend-icon="mdiDownload">Download Template</v-btn>
            </template>
        </PageHeader>

        <v-card variant="flat" rounded="xl" border class="shadow-xs">
            <form class="space-y-4 p-6" @submit.prevent="submit">
            <v-file-input
                :model-value="form.file"
                label="File (.xlsx/.csv) *"
                accept=".xlsx,.xls,.csv"
                prepend-icon=""
                prepend-inner-icon="$file"
                :error-messages="form.errors.file"
                @update:model-value="(file) => (form.file = (Array.isArray(file) ? file[0] : file) ?? null)"
            />
            <v-select v-model="form.mode" :items="modes" item-title="label" item-value="value" label="Mode" :error-messages="form.errors.mode" />
            <v-checkbox v-model="form.save_report" label="Simpan report JSON" color="primary" density="compact" hide-details />
            <v-btn type="submit" color="primary" variant="flat" :prepend-icon="mdiUpload" :loading="form.processing" :disabled="!form.file">Proses</v-btn>
            </form>
        </v-card>

        <v-card v-if="results" variant="flat" rounded="xl" border class="space-y-4 p-6! shadow-xs">
            <h2 class="text-lg font-semibold text-gray-900">Hasil</h2>
            <ImportSummaryCards :items="results" />
            <v-btn v-if="reportUrl" :href="reportUrl" variant="tonal" color="neutral" size="small" :prepend-icon="mdiDownload">Download Report</v-btn>
        </v-card>
    </div>
</template>
