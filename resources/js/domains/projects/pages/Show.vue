<script setup lang="ts">
import { mdiFilePdfBox, mdiPencil } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import BaTemplateSetup from '@/domains/projects/components/BaTemplateSetup.vue';
import type { BaTypeOption, ProjectDetail, ProjectDetailRegion, ProjectDetailSpk } from '@/domains/projects/types/project';
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// Project detail (ProjectController::show): info, regions, SPKs and the BA templates per SPK.

const props = defineProps<{
    project: ProjectDetail;
    regions: ProjectDetailRegion[];
    spks: ProjectDetailSpk[];
    baTypes: BaTypeOption[];
    baTemplateDeletable: Record<string, boolean>;
}>();

setLayoutProps({ title: 'Detail Proyek' });

const formatDate = (value: string | null) =>
    value ? new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : '-';

const regionText = (region: ProjectDetailRegion) =>
    [region.padukuhan, region.kelurahan, region.kecamatan, region.kota_kabupaten, region.provinsi].filter(Boolean).join(', ');

const info = [
    { label: 'Kode Proyek', value: props.project.kode_proyek },
    { label: 'Area', value: props.project.area || '-' },
    { label: 'Nomor SPK', value: props.project.nomor_spk || '-' },
    { label: 'Tanggal Mulai', value: formatDate(props.project.tanggal_mulai) },
    { label: 'Tanggal Selesai', value: formatDate(props.project.tanggal_selesai) },
    { label: 'Calon Pelanggan', value: props.project.customers_count.toLocaleString('id-ID') },
    { label: 'Pengguna', value: props.project.users_count.toLocaleString('id-ID') },
];
</script>

<template>
    <Head :title="`Proyek ${project.nama_proyek}`" />

    <div class="space-y-6">
        <PageHeader :title="project.nama_proyek" :subtitle="project.kode_proyek" back-url="/projects">
            <template #badges>
                <v-chip size="small" variant="tonal" :color="project.is_active ? 'success' : 'neutral'">
                    {{ project.is_active ? 'Aktif' : 'Nonaktif' }}
                </v-chip>
            </template>
            <template #actions>
                <v-btn color="warning" variant="flat" :prepend-icon="mdiPencil" @click="router.visit(`/projects/${project.id}/edit`)">Edit</v-btn>
            </template>
        </PageHeader>

        <div class="grid gap-6 lg:grid-cols-3">
            <SectionCard title="Informasi Proyek" icon="info-circle" class="lg:col-span-2">
                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div v-for="item in info" :key="item.label">
                        <dt class="text-gray-500">{{ item.label }}</dt>
                        <dd class="font-medium text-gray-900">{{ item.value }}</dd>
                    </div>
                </dl>
            </SectionCard>

            <SectionCard title="Wilayah" icon="map-marker-alt" :description="`${regions.length} wilayah kerja`">
                <ul v-if="regions.length" class="max-h-64 space-y-1.5 overflow-y-auto text-sm text-gray-700">
                    <li v-for="(region, index) in regions" :key="index">{{ regionText(region) }}</li>
                </ul>
                <EmptyState v-else icon="map" title="Belum ada wilayah" />
            </SectionCard>
        </div>

        <SectionCard title="Dokumen SPK" icon="file-contract">
            <ul v-if="spks.length" class="divide-y divide-gray-100 rounded-lg border border-gray-200">
                <li v-for="spk in spks" :key="spk.id" class="flex items-center gap-3 p-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium text-gray-900">{{ spk.judul_spk }}</div>
                        <div class="text-xs text-gray-500">
                            No: {{ spk.nomor_spk || '-' }}<span v-if="spk.keterangan"> · {{ spk.keterangan }}</span>
                        </div>
                    </div>
                    <v-btn v-if="spk.file_url" :href="spk.file_url" target="_blank" rel="noopener" size="small" variant="tonal" :prepend-icon="mdiFilePdfBox">
                        Lihat SPK
                    </v-btn>
                </li>
            </ul>
            <EmptyState v-else icon="file-contract" title="Belum ada SPK" />
        </SectionCard>

        <BaTemplateSetup :project-id="project.id" :spks="spks" :ba-types="baTypes" :deletable="baTemplateDeletable" />
    </div>
</template>
