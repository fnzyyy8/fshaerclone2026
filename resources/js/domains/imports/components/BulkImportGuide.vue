<script setup lang="ts">
// How-to and column list of the bulk customer update import.

defineProps<{ allowedColumns: string[] }>();

const example = [
    ['447100', 'Budi Santoso', '003', '027', '24100048703', 'Sinduadi'],
    ['447101', 'Siti Aminah', '005', '028', '24100048704', 'Caturtunggal'],
];
</script>

<template>
    <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
        <h4 class="mb-2 font-semibold text-blue-900"><i class="fas fa-info-circle mr-2"></i>Informasi Import</h4>
        <p class="mb-2">Fitur ini <strong>mengupdate data pelanggan yang sudah ada</strong> secara massal.</p>
        <ol class="ml-2 list-inside list-decimal space-y-1">
            <li>Kolom <code class="rounded-sm bg-blue-100 px-1">reff_id</code> wajib, sebagai identifier.</li>
            <li>Tambahkan kolom lain yang ingin diupdate (nama kolom sesuai database).</li>
            <li>Hanya baris dengan <code class="rounded-sm bg-blue-100 px-1">reff_id</code> yang ditemukan yang diupdate.</li>
            <li><strong>Kolom kosong diabaikan</strong>; nilai lama tetap dipertahankan. Kolom yang tidak ada di Excel tidak diubah.</li>
            <li>Untuk mengosongkan nilai (NULL), gunakan edit manual di halaman detail pelanggan.</li>
        </ol>
    </div>

    <div class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-xs">
        <h3 class="text-lg font-semibold">Format File Excel/CSV</h3>
        <div>
            <h4 class="mb-2 font-medium text-gray-700">Kolom opsional (dapat diupdate):</h4>
            <div class="grid grid-cols-1 gap-2 rounded-sm border bg-gray-50 p-4 font-mono text-sm md:grid-cols-2 lg:grid-cols-3">
                <div v-for="column in allowedColumns" :key="column"><i class="fas fa-check mr-2 text-xs text-green-600"></i>{{ column }}</div>
            </div>
        </div>
        <div class="overflow-x-auto rounded-sm border border-yellow-200 bg-yellow-50 p-3">
            <h4 class="mb-2 font-medium text-yellow-900"><i class="fas fa-table mr-2"></i>Contoh Format Excel</h4>
            <table class="min-w-full border border-gray-300 text-xs">
                <thead class="bg-gray-100">
                    <tr><th v-for="h in ['reff_id', 'nama_pelanggan', 'rt', 'rw', 'no_bagi', 'kelurahan']" :key="h" class="border border-gray-300 px-2 py-1">{{ h }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="row in example" :key="row[0]"><td v-for="cell in row" :key="cell" class="border border-gray-300 bg-white px-2 py-1">{{ cell }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
