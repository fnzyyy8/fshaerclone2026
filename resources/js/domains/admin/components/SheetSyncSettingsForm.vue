<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import type { SheetSyncSettings } from '@/domains/admin/types/sync-sheets';
import FormErrorSummary from '@/shared/components/form/FormErrorSummary.vue';
import FormField from '@/shared/components/form/FormField.vue';
import SelectInput from '@/shared/components/form/SelectInput.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
import ToggleSwitch from '@/shared/components/form/ToggleSwitch.vue';

// Target sheet + auto-sync schedule.

const props = defineProps<{ settings: SheetSyncSettings }>();

const form = useForm({ ...props.settings });

const modes = [
    { value: 'interval', label: 'Secara Berulang (Interval)' },
    { value: 'daily', label: 'Satu Kali Sehari (Waktu Tetap)' },
];

function submit(): void {
    form.post('/admin/sync-sheets/update-settings', { preserveScroll: true });
}
</script>

<template>
    <div class="flex h-full flex-col overflow-hidden rounded-xl border border-gray-100 bg-white shadow-lg lg:col-span-2">
        <div class="flex items-center gap-3 border-b border-gray-100 px-6 pt-5 pb-3">
            <div class="rounded-lg bg-blue-100 p-2.5"><i class="fas fa-cog text-lg text-blue-600"></i></div>
            <h2 class="text-xl font-bold text-gray-800">Konfigurasi Target Data</h2>
        </div>

        <form class="flex flex-1 flex-col gap-6 p-6" @submit.prevent="submit">
            <div class="flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
                <i class="fas fa-info-circle mt-1 text-blue-500"></i>
                <div>
                    Sistem hanya mengekstrak pembersihan nilai cell <em>(Clear Values)</em> tanpa menghapus format tabel (warna/border). Anda bebas berinovasi merancang baris pertama sebagai Header Custom Anda.
                </div>
            </div>
            <FormErrorSummary :errors="form.errors" />

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <FormField label="Google Spreadsheet ID" hint="Kumpulan teks acak di dalam URL target Anda.">
                    <TextInput v-model="form.spreadsheet_id" required placeholder="Contoh: 1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74O..." />
                </FormField>
                <FormField label="Nama Sheet (Tab Name)" hint="Case Sensitive (huruf besar kecil wajib akurat).">
                    <TextInput v-model="form.sheet_name" required placeholder="Contoh: Recap JARS" />
                </FormField>
                <FormField label="Mulai Cetak Data Dari Baris Ke (Start Row)" hint="Sistem akan secara otomatis me-resize Google Sheets dari baris awal ini ke bawah.">
                    <TextInput v-model="form.start_row" type="number" min="2" required />
                </FormField>
            </div>

            <hr class="border-gray-200" />
            <h3 class="text-sm font-bold text-gray-700"><i class="fas fa-robot mr-2"></i> Pengaturan Otomatisasi (Cron Job)</h3>
            <div>
                <span class="mb-3 block text-sm font-medium text-gray-700">Status Auto-Sync Background</span>
                <ToggleSwitch v-model="form.auto_sync_enabled" label="Scheduler Sistem Aktif" />
            </div>

            <div class="grid grid-cols-1 gap-6 rounded-lg border border-gray-200 bg-gray-50 p-5 md:grid-cols-2">
                <FormField label="Mode Target Dieksekusi"><SelectInput v-model="form.sync_mode" :options="modes" /></FormField>
                <FormField v-if="form.sync_mode === 'interval'" label="Durasi Delay Per Eksekusi (menit)">
                    <TextInput v-model="form.sync_interval_minutes" type="number" min="1" required class="text-right" />
                </FormField>
                <FormField v-else label="Pada Jam Berapa Tepatnya?" hint="Mengikuti Waktu Indonesia Barat (WIB)">
                    <TextInput v-model="form.sync_time" type="time" required />
                </FormField>
            </div>

            <div class="mt-auto flex justify-end border-t border-gray-100 pt-4">
                <button type="submit" :disabled="form.processing" class="flex items-center gap-2 rounded-lg bg-blue-600 px-6 py-3 font-semibold text-white shadow-md hover:bg-blue-700 disabled:opacity-60">
                    <i class="fas fa-save"></i><span>Simpan Pengaturan</span>
                </button>
            </div>
        </form>
    </div>
</template>
