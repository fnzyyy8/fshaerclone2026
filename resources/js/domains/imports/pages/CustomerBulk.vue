<script setup lang="ts">
import { Head, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import BulkImportGuide from '@/domains/imports/components/BulkImportGuide.vue';
import BulkImportReport from '@/domains/imports/components/BulkImportReport.vue';
import ExcelFileInput from '@/domains/imports/components/ExcelFileInput.vue';
import type { BulkPreview, BulkResults } from '@/domains/imports/types/import';
import CheckboxInput from '@/shared/components/form/CheckboxInput.vue';
import FormField from '@/shared/components/form/FormField.vue';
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

        <form class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-xs" @submit.prevent="submit('preview')">
            <FormField label="Pilih File (.xlsx / .xls / .csv)" required hint="Maksimal ukuran file: 5MB" :error="form.errors.file">
                <ExcelFileInput v-model="form.file" required :invalid="!!form.errors.file" />
            </FormField>
            <div class="border-t border-gray-200 pt-4 text-sm">
                <CheckboxInput v-model="form.force_update" label="Force Update (Timpa Data yang Sudah Ada)" />
                <p class="mt-1 ml-6 text-xs text-gray-600">
                    <strong>Tidak dicentang:</strong> hanya kolom yang masih kosong di database yang diupdate.
                    <strong>Dicentang:</strong> semua kolom di Excel menimpa data yang sudah ada.
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <button type="submit" :disabled="form.processing || !form.file" class="inline-flex items-center gap-2 rounded-lg bg-yellow-600 px-6 py-3 text-white hover:bg-yellow-700 disabled:opacity-50">
                    <i class="fas" :class="form.processing ? 'fa-spinner animate-spin' : 'fa-eye'"></i>Preview (Dry Run)
                </button>
                <button type="button" :disabled="form.processing || !form.file" class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-6 py-3 text-white hover:bg-blue-700 disabled:opacity-50" @click="submit('commit')">
                    <i class="fas fa-upload"></i>Commit (Langsung Simpan)
                </button>
            </div>
        </form>

        <section v-if="preview" class="space-y-4 rounded-lg border-2 border-yellow-400 bg-yellow-50 p-6 shadow-lg">
            <div>
                <h2 class="text-xl font-semibold text-yellow-900"><i class="fas fa-eye mr-2"></i>Preview Mode - Data Belum Tersimpan</h2>
                <p class="mt-1 text-sm text-yellow-800">{{ preview.message }}</p>
            </div>
            <BulkImportReport v-if="preview.summary" :summary="preview.summary" preview />
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border-2 border-blue-400 bg-white p-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">Lanjutkan Import?</h3>
                    <p class="text-sm text-gray-600">Simpan perubahan di atas ke database.</p>
                </div>
                <button type="button" class="inline-flex items-center gap-2 rounded-lg bg-green-600 px-6 py-3 font-semibold text-white hover:bg-green-700" @click="commitPreview">
                    <i class="fas fa-check-circle"></i>Commit &amp; Simpan
                </button>
            </div>
        </section>

        <section v-if="results" class="space-y-4 rounded-lg border p-6" :class="results.success ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50'">
            <h2 class="text-lg font-semibold" :class="results.success ? 'text-green-900' : 'text-red-900'">
                <i class="fas mr-2" :class="results.success ? 'fa-check-circle' : 'fa-exclamation-circle'"></i>{{ results.success ? 'Import Berhasil!' : 'Import Gagal' }}
            </h2>
            <p class="text-sm" :class="results.success ? 'text-green-800' : 'text-red-800'">{{ results.message }}</p>
            <BulkImportReport v-if="results.success && results.summary" :summary="results.summary" :preview="false" />
            <ul v-else-if="results.errors?.length" class="space-y-1 text-sm text-red-700">
                <li v-for="(error, i) in results.errors" :key="i"><i class="fas fa-times-circle mr-2"></i>{{ error }}</li>
            </ul>
        </section>
    </div>
</template>
