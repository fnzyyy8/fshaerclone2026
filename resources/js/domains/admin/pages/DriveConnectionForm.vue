<script setup lang="ts">
import { mdiContentSave } from '@mdi/js';
import { Head, setLayoutProps, useForm } from '@inertiajs/vue3';
import GoogleQuotaRules from '@/domains/admin/components/GoogleQuotaRules.vue';
import type { DriveConnectionFormData } from '@/domains/admin/types/drive';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// /admin/drive-connections/create and /{id}/edit: the stakeholder, the approved Google
// account, projects and contents. The token is made on save (shown on the connection page).

const props = defineProps<{
    connection: DriveConnectionFormData | null;
    projects: { id: number; nama_proyek: string }[];
    contents: Record<string, string>;
}>();

const editing = !!props.connection;
const title = editing ? 'Edit Koneksi Google Drive' : 'Tambah Koneksi Google Drive';
setLayoutProps({ title });

const form = useForm({
    name: props.connection?.name ?? '',
    approved_email: props.connection?.approved_email ?? '',
    project_ids: props.connection?.project_ids ?? (props.projects.length === 1 ? [props.projects[0].id] : []),
    contents: props.connection?.contents ?? Object.keys(props.contents),
});

function submit(): void {
    if (editing) form.put(`/admin/drive-connections/${props.connection!.id}`);
    else form.post('/admin/drive-connections');
}
</script>

<template>
    <Head :title="title" />

    <div class="space-y-6">
        <PageHeader :title="title" back-url="/admin/drive-connections" back-label="Koneksi Google Drive" />

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-5">
            <SectionCard title="Data Koneksi" class="xl:col-span-3">
                <form class="space-y-4" @submit.prevent="submit">
                    <v-text-field v-model="form.name" label="Nama stakeholder *" placeholder="mis. PGN Area Yogyakarta" :error-messages="form.errors.name" />
                    <v-text-field
                        v-model="form.approved_email"
                        type="email"
                        label="Email Google yang disetujui *"
                        hint="Apps Script harus dipasang dan dijalankan dengan akun ini; akun lain ditolak."
                        persistent-hint
                        :error-messages="form.errors.approved_email"
                    />
                    <v-select
                        v-model="form.project_ids"
                        :items="projects"
                        item-title="nama_proyek"
                        item-value="id"
                        label="Proyek *"
                        multiple
                        chips
                        closable-chips
                        :error-messages="form.errors.project_ids"
                    />
                    <div>
                        <div class="mb-1 text-sm font-medium text-gray-700">Isi yang dikirim *</div>
                        <v-checkbox
                            v-for="(label, key) in contents"
                            :key="key"
                            v-model="form.contents"
                            :value="key"
                            :label="label"
                            density="compact"
                            hide-details
                            color="primary"
                        />
                        <div v-if="form.errors.contents" class="mt-1 text-xs text-red-600">{{ form.errors.contents }}</div>
                        <p class="mt-2 text-xs text-gray-500">Dokumen & foto dikirim setelah modul di-approve Tracer lalu CGP. Spreadsheet berisi semua calon pelanggan proyek dengan kolom seperti export (sheet Laporan & Data Pelanggan, tanpa link foto) dan diperbarui setiap data berubah.</p>
                    </div>
                    <div class="flex justify-end">
                        <v-btn type="submit" color="primary" variant="flat" :prepend-icon="mdiContentSave" :loading="form.processing">
                            {{ editing ? 'Simpan Perubahan' : 'Simpan & Buat Token' }}
                        </v-btn>
                    </div>
                </form>
            </SectionCard>

            <SectionCard title="Aturan dari Google" class="xl:col-span-2">
                <GoogleQuotaRules />
            </SectionCard>
        </div>
    </div>
</template>
