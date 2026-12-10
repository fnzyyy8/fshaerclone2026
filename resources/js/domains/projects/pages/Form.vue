<script setup lang="ts">
import { Head, Link, setLayoutProps } from '@inertiajs/vue3';
import LocationDatalists from '@/domains/projects/components/LocationDatalists.vue';
import ProjectRegionRowFields from '@/domains/projects/components/ProjectRegionRowFields.vue';
import ProjectSpkRowFields from '@/domains/projects/components/ProjectSpkRowFields.vue';
import { useProjectForm } from '@/domains/projects/composables/useProjectForm';
import type { LocationHierarchy, ProjectFormData, ProjectRegion, ProjectSpkRow } from '@/domains/projects/types/project';
import CheckboxInput from '@/shared/components/form/CheckboxInput.vue';
import FormErrorSummary from '@/shared/components/form/FormErrorSummary.vue';
import FormField from '@/shared/components/form/FormField.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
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

const addButtonClass =
    'inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-aergas-navy px-3.5 py-2 text-xs font-semibold text-white transition-colors hover:bg-aergas-navy-dark';
</script>

<template>
    <Head :title="title" />

    <div class="mx-auto max-w-5xl space-y-6">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ isEdit ? 'Edit Proyek' : 'Tambah Proyek Baru' }}</h1>
                <p class="mt-1 text-sm text-gray-600">
                    Atur identitas proyek, SPK, jadwal, dan cakupan wilayah (fleksibel multi provinsi/kota/kecamatan/kelurahan).
                </p>
            </div>
            <Link href="/projects" class="inline-flex items-center gap-2 rounded-lg bg-gray-500 px-4 py-2 text-sm font-medium text-white hover:bg-gray-600">
                <i class="fas fa-arrow-left"></i><span>Kembali</span>
            </Link>
        </div>

        <FormErrorSummary :errors="form.errors" />

        <form class="space-y-6" @submit.prevent="submit">
            <SectionCard title="Informasi Proyek & SPK" icon="briefcase">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <FormField label="Nama Proyek" required :error="form.errors.nama_proyek">
                        <TextInput v-model="form.nama_proyek" required placeholder="Contoh: Jargas Jabebog / Jargas Surabaya Barat" />
                    </FormField>
                    <FormField label="Kode Unik Proyek" required :error="form.errors.kode_proyek">
                        <TextInput v-model="form.kode_proyek" required class="font-mono uppercase" placeholder="Contoh: PRJ-JBB-2026 / SBY-BRT-01" />
                    </FormField>
                    <FormField label="Area" :error="form.errors.area" hint="Tercetak di semua PDF BA. Kosong = kota/kabupaten pelanggan.">
                        <TextInput v-model="form.area" maxlength="120" placeholder="Contoh: Sleman" />
                    </FormField>
                    <FormField label="Tanggal Mulai" :error="form.errors.tanggal_mulai">
                        <TextInput v-model="form.tanggal_mulai" type="date" />
                    </FormField>
                    <FormField label="Tanggal Selesai" :error="form.errors.tanggal_selesai">
                        <TextInput v-model="form.tanggal_selesai" type="date" />
                    </FormField>
                    <div class="flex flex-wrap items-center gap-6 pt-2 md:col-span-2">
                        <CheckboxInput v-model="form.is_active" label="Proyek Aktif" />
                        <CheckboxInput v-model="form.has_padukuhan_detail" label="Terdapat detail Padukuhan / Desa" />
                    </div>
                </div>
            </SectionCard>

            <SectionCard
                title="Dokumen SPK & Amandemen"
                icon="file-contract"
                description="Tambahkan SPK Pertama, SPK Amandemen 1, dst. beserta nomor, keterangan amandemen, dan file dokumen (PDF/JPG/PNG maks. 10MB). Nomor SPK terakhir otomatis digunakan pada dokumen Berita Acara."
            >
                <template #actions>
                    <button type="button" :class="addButtonClass" @click="addSpk"><i class="fas fa-plus"></i><span>Tambah SPK / Amandemen</span></button>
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
                    <button type="button" :class="addButtonClass" @click="addRegion"><i class="fas fa-plus"></i><span>Tambah Baris Wilayah</span></button>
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
                <Link href="/projects" class="rounded-lg bg-gray-100 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-200">Batal</Link>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-6 py-2.5 text-sm font-semibold text-white transition-all hover:shadow-md disabled:opacity-60"
                >
                    <i class="fas fa-save mr-1.5"></i>{{ isEdit ? 'Simpan Perubahan' : 'Simpan Proyek' }}
                </button>
            </div>
        </form>
    </div>
</template>
