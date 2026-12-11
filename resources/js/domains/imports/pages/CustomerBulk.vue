<script setup lang="ts">
import { mdiCheckCircle, mdiEye, mdiUpload } from '@mdi/js';
import { Head, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import BulkImportGuide from '@/domains/imports/components/BulkImportGuide.vue';
import BulkImportReport from '@/domains/imports/components/BulkImportReport.vue';
import type { BulkPreview, BulkResults } from '@/domains/imports/types/import';
import PageHeader from '@/shared/components/ui/PageHeader.vue';

// /customers/import-bulk-data — was resources/views/imports/calon-pelanggan-bulk.blade.php.
// Preview stores the file on the server (temp_file); "Commit & Simpan" reuses it.

const props = defineProps<{ allowedColumns: string[]; preview: BulkPreview | null; results: BulkResults | null }>();

setLayoutProps({ title: 'Import Data Calon Pelanggan' });

const URL = '/customers/import-bulk-data';

const form = useForm({ file: null as File | null, force_update: false, mode: 'preview' });

function submit(mode: 'preview' | 'commit'): void {
    form.transform((data) => ({ ...data, mode, force_update: data.force_update ? 1 : 0 })).post(URL, { forceFormData: true, preserveScroll: true });
}

function commitPreview(): void {
    if (!props.preview?.temp_file) return;
    router.post(URL, { mode: 'commit', temp_file: props.preview.temp_file, force_update: props.preview.force_update ? 1 : 0 }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Import Data Calon Pelanggan" />

    <div class="mx-auto max-w-5xl space-y-6">
        <PageHeader title="Import Data Calon Pelanggan" back-url="/customers" back-is-external />

        <BulkImportGuide :allowed-columns="allowedColumns" />

        <v-card variant="flat" rounded="xl" border class="shadow-xs">
            <form class="space-y-4 p-6" @submit.prevent="submit('preview')">
            <v-file-input
                :model-value="form.file"
                label="Pilih File (.xlsx / .xls / .csv) *"
                accept=".xlsx,.xls,.csv"
                prepend-icon=""
                prepend-inner-icon="$file"
                hint="Maksimal ukuran file: 5MB"
                persistent-hint
                :error-messages="form.errors.file"
                @update:model-value="(file) => (form.file = (Array.isArray(file) ? file[0] : file) ?? null)"
            />
            <div class="pt-2 text-sm">
                <v-checkbox v-model="form.force_update" label="Force Update (Timpa Data yang Sudah Ada)" color="primary" density="compact" hide-details />
                <p class="mt-1 ml-10 text-xs text-gray-600">
                    <strong>Tidak dicentang:</strong> hanya kolom yang masih kosong di database yang diupdate.
                    <strong>Dicentang:</strong> semua kolom di Excel menimpa data yang sudah ada.
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <v-btn type="submit" color="warning" variant="flat" height="44" :prepend-icon="mdiEye" :loading="form.processing" :disabled="!form.file">Preview (Dry Run)</v-btn>
                <v-btn color="primary" variant="flat" height="44" :prepend-icon="mdiUpload" :disabled="form.processing || !form.file" @click="submit('commit')">Commit (Langsung Simpan)</v-btn>
            </div>
            </form>
        </v-card>

        <v-card v-if="preview" variant="flat" rounded="xl" border class="space-y-4 p-6! shadow-xs">
            <v-alert type="warning" variant="tonal" title="Preview Mode - Data Belum Tersimpan" class="text-sm">{{ preview.message }}</v-alert>
            <BulkImportReport v-if="preview.summary" :summary="preview.summary" preview />
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 p-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">Lanjutkan Import?</h3>
                    <p class="text-sm text-gray-600">Simpan perubahan di atas ke database.</p>
                </div>
                <v-btn color="success" variant="flat" height="44" :prepend-icon="mdiCheckCircle" @click="commitPreview">Commit &amp; Simpan</v-btn>
            </div>
        </v-card>

        <v-card v-if="results" variant="flat" rounded="xl" border class="space-y-4 p-6! shadow-xs">
            <v-alert :type="results.success ? 'success' : 'error'" variant="tonal" :title="results.success ? 'Import Berhasil!' : 'Import Gagal'" class="text-sm">
                {{ results.message }}
            </v-alert>
            <BulkImportReport v-if="results.success && results.summary" :summary="results.summary" :preview="false" />
            <ul v-else-if="results.errors?.length" class="space-y-1 text-sm text-red-700">
                <li v-for="(error, i) in results.errors" :key="i"><i class="fas fa-times-circle mr-2"></i>{{ error }}</li>
            </ul>
        </v-card>
    </div>
</template>
