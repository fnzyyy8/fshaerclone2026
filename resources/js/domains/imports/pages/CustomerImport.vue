<script setup lang="ts">
import { mdiAlertCircle, mdiDownload, mdiUpload } from '@mdi/js';
import { Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import ImportSummaryCards from '@/domains/imports/components/ImportSummaryCards.vue';
import type { CustomerImportResults, ImportProject, SummaryItem } from '@/domains/imports/types/import';
import PhotoUploadField from '@/shared/components/photo/PhotoUploadField.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';

// /imports/calon-pelanggan: one project per file (ImportController + CustomerImportService).
// Dry-run checks every row; rows with an anomaly (ID Reff / No KTP ganda, wilayah di luar
// cakupan, ...) are listed with their reasons and never saved.

const props = defineProps<{
    projects: ImportProject[];
    templateUrl: string;
    importUrl: string;
    columns: string[];
    jenis: string[];
    results: CustomerImportResults | null;
}>();

setLayoutProps({ title: 'Import Calon Pelanggan' });

const form = useForm({
    project_id: props.projects.length === 1 ? props.projects[0].id : (null as number | null),
    file: null as File | null,
    mode: 'dry-run',
});

const modes = [
    { value: 'dry-run', label: 'Dry-run (cek saja, tidak disimpan)' },
    { value: 'commit', label: 'Commit (simpan baris yang valid)' },
];
const projectItems = computed(() => props.projects.map((p) => ({ value: p.id, title: `${p.nama_proyek} (${p.kode_proyek})` })));
const templateHref = computed(() => (form.project_id ? `${props.templateUrl}?project_id=${form.project_id}` : props.templateUrl));

const summary = computed<SummaryItem[]>(() => {
    const r = props.results;
    if (!r) return [];
    const done = r.mode === 'commit';
    return [
        { label: done ? 'Dibuat' : 'Akan dibuat', value: r.created, color: 'green' },
        { label: done ? 'Diperbarui' : 'Akan diperbarui', value: r.updated, color: 'blue' },
        { label: 'Tidak berubah', value: r.unchanged, color: 'yellow' },
        { label: 'Ditolak', value: r.failed.length, color: 'red' },
    ];
});

function submit(): void {
    form.post(props.importUrl, { forceFormData: true, preserveScroll: true });
}
</script>

<template>
    <Head title="Import Calon Pelanggan" />

    <div class="mx-auto max-w-5xl space-y-6">
        <PageHeader title="Import Calon Pelanggan">
            <template #actions>
                <v-btn :href="templateHref" download color="success" variant="flat" :prepend-icon="mdiDownload">Download Template</v-btn>
            </template>
        </PageHeader>

        <v-card variant="flat" rounded="xl" border class="shadow-xs">
            <form class="space-y-4 p-6" @submit.prevent="submit">
                <v-select
                    v-model="form.project_id"
                    :items="projectItems"
                    label="Proyek *"
                    hint="Semua baris masuk ke proyek ini; wilayah dicek terhadap cakupan proyek."
                    persistent-hint
                    :error-messages="form.errors.project_id"
                />
                <PhotoUploadField
                    v-model="form.file"
                    label="File (.xlsx/.csv) *"
                    field="import_file"
                    :accept="['.xlsx', '.xls', '.csv']"
                    compact
                    :error-messages="form.errors.file"
                />
                <v-select v-model="form.mode" :items="modes" item-title="label" item-value="value" label="Mode" :error-messages="form.errors.mode" />
                <v-btn type="submit" color="primary" variant="flat" :prepend-icon="mdiUpload" :loading="form.processing" :disabled="!form.file || !form.project_id">
                    Proses
                </v-btn>
            </form>
        </v-card>

        <v-alert type="info" variant="tonal" density="compact" class="text-sm" title="Aturan import">
            <ul class="mt-1 list-disc space-y-1 pl-5">
                <li>Kolom: {{ columns.join(', ') }}. Export di Data Calon Pelanggan (sheet "Data Pelanggan") memakai kolom yang sama.</li>
                <li>ID Reff baru dibuat; ID Reff yang sudah ada di proyek ini diperbarui (sel kosong tidak mengubah data).</li>
                <li>Baris ditolak bila ID Reff / No KTP ganda, ID Reff terdaftar di proyek lain, No KTP milik pelanggan lain, wilayah di luar cakupan proyek, atau kelurahan/kecamatan tidak konsisten.</li>
                <li>Jenis Pelanggan: {{ jenis.join(', ') }}.</li>
            </ul>
        </v-alert>

        <v-card v-if="results" variant="flat" rounded="xl" border class="space-y-4 p-6! shadow-xs">
            <div>
                <h2 class="text-lg font-semibold text-gray-900">Hasil {{ results.mode === 'commit' ? 'Import' : 'Dry-run' }}</h2>
                <p class="text-sm text-gray-500">{{ results.file }} · {{ results.project }} · {{ results.total }} baris</p>
            </div>
            <v-alert v-if="results.error" type="error" variant="tonal" density="compact">{{ results.error }}</v-alert>
            <template v-else>
                <ImportSummaryCards :items="summary" />
                <v-alert v-if="results.mode === 'dry-run' && !results.failed.length" type="success" variant="tonal" density="compact">
                    Semua baris valid. Pilih mode Commit lalu Proses untuk menyimpan.
                </v-alert>
                <div v-if="results.failed.length">
                    <h3 class="mb-2 flex items-center gap-2 font-semibold text-red-700">
                        <v-icon :icon="mdiAlertCircle" size="small" /> Baris ditolak ({{ results.failed.length }})
                    </h3>
                    <v-table density="compact" class="rounded-lg border">
                        <thead>
                            <tr>
                                <th class="w-20">Baris</th>
                                <th class="w-36">ID Reff</th>
                                <th>Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in results.failed" :key="item.row">
                                <td>{{ item.row }}</td>
                                <td class="font-mono">{{ item.reff ?? '-' }}</td>
                                <td>
                                    <ul class="list-disc py-1 pl-4 text-sm">
                                        <li v-for="error in item.errors" :key="error">{{ error }}</li>
                                    </ul>
                                </td>
                            </tr>
                        </tbody>
                    </v-table>
                </div>
            </template>
        </v-card>
    </div>
</template>
