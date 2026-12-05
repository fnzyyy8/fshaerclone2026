<template>
    <!-- Static how-to of the Evidence import page. -->
    <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded-lg border border-blue-200 bg-blue-50 p-4">
            <h3 class="mb-2 font-semibold text-blue-900"><i class="fas fa-info-circle mr-2"></i>Petunjuk Penggunaan</h3>
            <ul class="ml-5 list-disc space-y-1 text-sm text-blue-800">
                <li>Download template, isi <code class="rounded-sm bg-blue-100 px-1">reff_id</code> dan <code class="rounded-sm bg-blue-100 px-1">nama_file</code> (tanpa ekstensi).</li>
                <li><strong>Upload semua foto ke satu folder Google Drive</strong>, lalu copy link foldernya.</li>
                <li>Pilih <strong>Module</strong> dan <strong>Tipe Evidence</strong> sesuai foto.</li>
                <li>Format foto: .jpg, .jpeg, .png, .pdf. Nama file di Drive harus sama dengan <code class="rounded-sm bg-blue-100 px-1">nama_file</code>.</li>
                <li>Gunakan <strong>Dry-run</strong> dulu untuk validasi sebelum commit.</li>
                <li class="text-green-700"><strong>Jika data SK/SR belum ada, sistem otomatis membuatnya.</strong></li>
            </ul>
        </div>
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            <h3 class="mb-2 font-semibold text-amber-900"><i class="fas fa-lightbulb mr-2"></i>Contoh</h3>
            <p>1. Folder Drive <code class="rounded-sm bg-amber-100 px-1">Evidence_Photos</code> berisi <code class="rounded-sm bg-amber-100 px-1">442439.jpg, 442432.pdf</code></p>
            <p class="mt-2">2. Link folder:</p>
            <div class="mt-1 rounded-sm bg-amber-100 p-2 font-mono text-xs">https://drive.google.com/drive/folders/1Abc123XyZ456...</div>
            <p class="mt-2">3. Isi Excel:</p>
            <table class="mt-1 border bg-white text-xs">
                <tr class="bg-amber-100"><th class="border px-2 py-1">reff_id</th><th class="border px-2 py-1">nama_file</th></tr>
                <tr><td class="border px-2 py-1">442439</td><td class="border px-2 py-1">442439</td></tr>
                <tr><td class="border px-2 py-1">442432</td><td class="border px-2 py-1">442432</td></tr>
            </table>
        </div>
    </div>
</template>
