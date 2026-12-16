<script setup lang="ts">
// Google Apps Script limits that apply to a stakeholder Drive connection
// (https://developers.google.com/apps-script/guides/services/quotas): consumer (gmail.com) vs Workspace.

const rules: { label: string; consumer: string; workspace: string }[] = [
    { label: 'Waktu jalan script', consumer: '6 menit / eksekusi', workspace: '6 menit / eksekusi' },
    { label: 'Eksekusi bersamaan', consumer: '30 / user', workspace: '30 / user' },
    { label: 'Spreadsheet dibuat', consumer: '250 / hari', workspace: '3.200 / hari' },
    { label: 'Penyimpanan Drive', consumer: '15 GB (gratis, dibagi dengan Gmail & Foto)', workspace: 'Sesuai paket' },
];
</script>

<template>
    <v-table density="compact" class="text-sm">
        <thead>
            <tr>
                <th>Batas</th>
                <th>Gmail</th>
                <th>Workspace</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="rule in rules" :key="rule.label">
                <td class="font-medium">{{ rule.label }}</td>
                <td>{{ rule.consumer }}</td>
                <td>{{ rule.workspace }}</td>
            </tr>
        </tbody>
    </v-table>
    <ul class="mt-3 list-disc space-y-1 pl-5 text-xs text-gray-600">
        <li>Web App wajib diakses <strong>Anyone</strong>; yang menjaga keamanannya adalah token di script.</li>
        <li>Peringatan "Google hasn't verified this app" wajar karena script milik akun sendiri.</li>
        <li>Kuota dihitung per akun Google dan direset 24 jam setelah request pertama.</li>
        <li>
            Google dapat mengubah kuota kapan saja tanpa pemberitahuan
            (<a href="https://developers.google.com/apps-script/guides/services/quotas" target="_blank" rel="noopener" class="text-blue-600 underline">sumber</a>).
        </li>
    </ul>
</template>
