<script setup lang="ts">
import { driveFolders } from '@/domains/admin/types/drive';

// How a stakeholder installs the JARS Drive connector (resources/apps-script/drive-connector.gs)
// in their own Google account: no Google Cloud Console needed. `email` is the approved account.

defineProps<{ email?: string; folderName?: string; hasCode?: boolean }>();
</script>

<template>
    <ol class="list-decimal space-y-3 pl-5 text-sm text-gray-700">
        <li>
            Login ke Google dengan akun yang disetujui
            <strong v-if="email">{{ email }}</strong><span v-else>(email stakeholder)</span>, lalu buka
            <a href="https://script.google.com/home/projects/create" target="_blank" rel="noopener" class="text-blue-600 underline">script.google.com</a>
            dan buat proyek baru (beri nama misalnya "JARS Drive").
        </li>
        <li>
            Hapus isi <code>Code.gs</code>, lalu tempel
            <template v-if="hasCode">seluruh <strong>Kode Apps Script</strong> di bawah (tombol Salin).</template>
            <template v-else>kode Apps Script yang muncul setelah koneksi ini disimpan (token sudah terisi otomatis).</template>
            Klik <strong>Simpan</strong> (ikon disket).
        </li>
        <li>
            Klik <strong>Deploy → New deployment</strong>, pilih jenis <strong>Web app</strong>, lalu isi:
            <ul class="mt-1 list-disc pl-5">
                <li>Execute as: <strong>Me</strong> ({{ email ?? 'akun stakeholder' }})</li>
                <li>Who has access: <strong>Anyone</strong></li>
            </ul>
        </li>
        <li>
            Klik <strong>Deploy</strong>, lalu <strong>Authorize access</strong> dan izinkan akses Google Drive. Bila muncul "Google hasn't verified this app", pilih
            <em>Advanced → Go to JARS Drive (unsafe)</em>; script ini milik akun Anda sendiri.
        </li>
        <li>Salin <strong>Web app URL</strong> (berakhiran <code>/exec</code>) dan tempel di kolom URL Web App, lalu klik <strong>Simpan &amp; Tes Koneksi</strong>.</li>
        <li>
            Koneksi aktif bila script berjalan sebagai email yang disetujui dan tokennya cocok. Folder
            <strong>{{ folderName ?? 'JARS - Nama Stakeholder' }}</strong> dibuat otomatis di Drive dengan susunan:
            <ul class="mt-1 list-disc pl-5 font-mono text-xs">
                <li v-for="folder in driveFolders" :key="folder">{{ folder }}</li>
            </ul>
        </li>
    </ol>
    <v-alert type="warning" variant="tonal" density="compact" class="mt-4 text-sm">
        Token bersifat rahasia: jangan dibagikan selain ke pemilik akun. Bila bocor, klik <strong>Buat Token Baru</strong>, lalu ganti kode Apps Script dan tes ulang.
        Mengubah kode tidak perlu deployment baru: pilih <em>Deploy → Manage deployments → Edit → Version: New version</em> agar URL tetap sama.
    </v-alert>
</template>
