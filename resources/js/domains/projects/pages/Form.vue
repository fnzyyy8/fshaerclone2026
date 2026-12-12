<script setup lang="ts">
import { mdiContentSave, mdiPlus } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import LocationDatalists from '@/domains/projects/components/LocationDatalists.vue';
import ProjectRegionRowFields from '@/domains/projects/components/ProjectRegionRowFields.vue';
import ProjectSpkRowFields from '@/domains/projects/components/ProjectSpkRowFields.vue';
import { useProjectForm } from '@/domains/projects/composables/useProjectForm';
import type { LocationHierarchy, ProjectFormData, ProjectRegion, ProjectSpkRow } from '@/domains/projects/types/project';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import FormErrorSummary from '@/shared/components/form/FormErrorSummary.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// /projects/create and /projects/{id}/edit — was resources/views/projects/form.blade.php.

const props = defineProps<{
    project: ProjectFormData;
    regions: ProjectRegion[];
    spks: Omit<ProjectSpkRow, 'file'>[];
    locationHierarchy: LocationHierarchy;
}>();

const isEdit = props.project.id !== null;
const title = isEdit ? 'Edit Proyek' : 'Tambah Proyek';
setLayoutProps({ title });

const { form, addSpk, removeSpk, addRegion, duplicateRegion, removeRegion, submit } = useProjectForm(props.project, props.regions, props.spks);

</script>

<template>
    <Head :title="title" />

    <div class="mx-auto max-w-5xl space-y-6">
        <PageHeader
            :title="isEdit ? 'Edit Proyek' : 'Tambah Proyek Baru'"
            subtitle="Atur identitas proyek, SPK, jadwal, dan cakupan wilayah (fleksibel multi provinsi/kota/kecamatan/kelurahan)."
            back-url="/projects"
        />

        <FormErrorSummary :errors="form.errors" />

        <form class="space-y-6" @submit.prevent="submit">
            <SectionCard title="Informasi Proyek" icon="briefcase">
                <div class="grid grid-cols-1 gap-x-5 gap-y-5 md:grid-cols-2">
                    <v-text-field
                        v-model="form.nama_proyek"
                        label="Nama Proyek *"
                        placeholder="Contoh: Jargas Jabebog / Jargas Surabaya Barat"
                        :error-messages="form.errors.nama_proyek"
                    />
                    <!-- Only the typed code is uppercase, not the label. -->
                    <v-text-field
                        v-model="form.kode_proyek"
                        label="Kode Unik Proyek *"
                        placeholder="Contoh: PRJ-JBB-2026"
                        class="[&_input]:font-mono [&_input]:uppercase"
                        :error-messages="form.errors.kode_proyek"
                    />
                    <DatePickerField v-model="form.tanggal_mulai" label="Tanggal Mulai" clearable :error-messages="form.errors.tanggal_mulai" />
                    <DatePickerField
                        v-model="form.tanggal_selesai"
                        label="Tanggal Selesai"
                        clearable
                        :min="form.tanggal_mulai || undefined"
                        :error-messages="form.errors.tanggal_selesai"
                    />
                    <v-text-field
                        v-model="form.area"
                        label="Area"
                        maxlength="120"
                        placeholder="Contoh: Sleman"
                        hint="Tercetak di semua PDF BA. Kosong = kota/kabupaten pelanggan."
                        persistent-hint
                        :error-messages="form.errors.area"
                    />
                    <div class="flex flex-wrap items-start gap-x-6 gap-y-1">
                        <v-checkbox v-model="form.is_active" label="Proyek Aktif" color="primary" density="compact" hide-details />
                        <v-checkbox v-model="form.has_padukuhan_detail" label="Terdapat detail Padukuhan / Desa" color="primary" density="compact" hide-details />
                    </div>
                </div>
            </SectionCard>

            <SectionCard
                title="Dokumen SPK & Amandemen"
                icon="file-contract"
                description="Tambahkan SPK Pertama, SPK Amandemen 1, dst. beserta nomor, keterangan amandemen, dan file dokumen (PDF/JPG/PNG maks. 10MB). Nomor SPK terakhir otomatis digunakan pada dokumen Berita Acara."
            >
                <template #actions>
                    <v-btn variant="tonal" color="primary" :prepend-icon="mdiPlus" @click="addSpk">Tambah SPK / Amandemen</v-btn>
                </template>
                <div class="space-y-4">
                    <ProjectSpkRowFields
                        v-for="(_, index) in form.spks"
                        :key="index"
                        v-model="form.spks[index]!"
                        :index="index"
                        :removable="form.spks.length > 1"
                        :errors="form.errors"
                        @remove="removeSpk(index)"
                    />
                </div>
            </SectionCard>

            <SectionCard
                title="Cakupan Wilayah Proyek"
                icon="map-marked-alt"
                description="Tambahkan satu atau beberapa wilayah (bisa lintas provinsi / kota / kecamatan / kelurahan). Form pendaftaran pelanggan hanya bisa memilih wilayah yang terdaftar di sini."
            >
                <template #actions>
                    <v-btn variant="tonal" color="primary" :prepend-icon="mdiPlus" @click="addRegion">Tambah Baris Wilayah</v-btn>
                </template>
                <LocationDatalists :hierarchy="locationHierarchy" />
                <div class="space-y-3">
                    <ProjectRegionRowFields
                        v-for="(_, index) in form.regions"
                        :key="index"
                        v-model="form.regions[index]!"
                        :index="index"
                        :with-padukuhan="form.has_padukuhan_detail"
                        :removable="form.regions.length > 1"
                        :errors="form.errors"
                        @duplicate="duplicateRegion(index)"
                        @remove="removeRegion(index)"
                    />
                </div>
            </SectionCard>

            <div class="flex items-center justify-end gap-3">
                <v-btn variant="tonal" color="neutral" height="42" @click="router.visit('/projects')">Batal</v-btn>
                <v-btn type="submit" color="primary" variant="flat" height="42" :prepend-icon="mdiContentSave" :loading="form.processing">
                    {{ isEdit ? 'Simpan Perubahan' : 'Simpan Proyek' }}
                </v-btn>
            </div>
        </form>
    </div>
</template>
