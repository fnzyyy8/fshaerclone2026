<script setup lang="ts">
import {mdiFilePdfBox, mdiPencil} from '@mdi/js';
import {Head, router, setLayoutProps, usePage} from '@inertiajs/vue3';
import BaTemplateSetup from '@/domains/projects/components/BaTemplateSetup.vue';
import type {
    BaTypeOption,
    ProjectDetail,
    ProjectDetailConversionItem,
    ProjectDetailRegion,
    ProjectDetailSpk
} from '@/domains/projects/types/project';
import DataTable, {type DataTableColumn} from '@/shared/components/ui/DataTable.vue';
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import {pdfTabUrl} from '@/shared/utils/pdf-tab';
import {computed} from "vue";

// Project detail (ProjectController::show): info, regions, SPKs and the BA templates per SPK.

const props = defineProps<{
    project: ProjectDetail;
    regions: ProjectDetailRegion[];
    spks: ProjectDetailSpk[];
    conversionItems: ProjectDetailConversionItem[];
    baTypes: BaTypeOption[];
    baTemplateDeletable: Record<string, boolean>;
}>();

setLayoutProps({title: 'Detail Proyek'});

const formatDate = (value: string | null) =>
    value ? new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    }) : '-';

const regionText = (region: ProjectDetailRegion) =>
    [region.padukuhan, region.kelurahan, region.kecamatan, region.kota_kabupaten, region.provinsi].filter(Boolean).join(', ');

const info = [
    {label: 'Kode Proyek', value: props.project.kode_proyek},
    {label: 'Area', value: props.project.area || '-'},
    {label: 'Nomor SPK', value: props.project.nomor_spk || '-'},
    {label: 'Tanggal Mulai', value: formatDate(props.project.tanggal_mulai)},
    {label: 'Tanggal Selesai', value: formatDate(props.project.tanggal_selesai)},
    {label: 'Calon Pelanggan', value: props.project.customers_count.toLocaleString('id-ID')},
    {label: 'Pengguna', value: props.project.users_count.toLocaleString('id-ID')},
];

const spkColumns: DataTableColumn[] = [
    {key: 'index', label: 'No', class: 'w-12'},
    {key: 'judul_spk', label: 'Judul SPK'},
    {key: 'nomor_spk', label: 'Nomor SPK'},
    {key: 'keterangan', label: 'Keterangan'},
    {key: 'file', label: 'Dokumen', class: 'w-36 text-right'},
];

// BA template placeholder of a conversion item.
const placeholder = (kode: string) => `{{konversi.${kode}}}`;

const isSuperAdmin = computed(() => usePage().props.auth.user?.roles.includes("super_admin") ?? false)
</script>

<template>
    <Head :title="`Proyek ${project.nama_proyek}`"/>

    <div class="space-y-6">
        <PageHeader :title="project.nama_proyek" :subtitle="project.kode_proyek" back-url="/projects">
            <template #badges>
                <v-chip size="small" variant="tonal" :color="project.is_active ? 'success' : 'neutral'">
                    {{ project.is_active ? 'Aktif' : 'Nonaktif' }}
                </v-chip>
            </template>
            <template v-if="isSuperAdmin" #actions>
                <v-btn color="warning" variant="flat" :prepend-icon="mdiPencil"
                       @click="router.visit(`/projects/${project.id}/edit`)">Edit
                </v-btn>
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
                <EmptyState v-else icon="map" title="Belum ada wilayah"/>
            </SectionCard>
        </div>

        <SectionCard title="Dokumen SPK" icon="file-contract" :description="`${spks.length} SPK`">
            <DataTable
                :columns="spkColumns"
                :paginator="{ data: spks, current_page: 1, per_page: Math.max(spks.length, 1), total: spks.length }"
                row-key="id"
                hide-footer
                empty-title="Belum ada SPK"
                empty-description="Tambahkan SPK lewat tombol Edit."
            >
                <template #cell-index="{ index }">{{ index + 1 }}</template>
                <template #cell-judul_spk="{ row }"><span class="font-medium text-gray-900">{{ row.judul_spk }}</span>
                </template>
                <template #cell-nomor_spk="{ row }">{{ row.nomor_spk || '-' }}</template>
                <template #cell-keterangan="{ row }"><span class="text-gray-600">{{ row.keterangan || '-' }}</span>
                </template>
                <template #cell-file="{ row }">
                    <v-btn v-if="row.file_url" :href="pdfTabUrl(row.file_url, row.judul_spk)" target="_blank"
                           rel="noopener" size="small" variant="tonal" :prepend-icon="mdiFilePdfBox">
                        Lihat SPK
                    </v-btn>
                    <span v-else class="text-gray-400">-</span>
                </template>
            </DataTable>
        </SectionCard>

        <SectionCard
            title="Alat Konversi"
            icon="fire"
            description="Jumlahnya diisi petugas SK. Salin penanda ke tabel template BA SK."
        >
            <ul v-if="conversionItems.length" class="divide-y divide-gray-100 text-sm">
                <li v-for="item in conversionItems" :key="item.kode" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span class="font-medium text-gray-900">
                        {{ item.nama }} <span class="text-gray-500">({{ item.satuan }})</span>
                        <v-chip v-if="!item.is_active" size="x-small" variant="tonal" color="neutral" class="ml-1">Nonaktif</v-chip>
                    </span>
                    <code class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs text-slate-700">{{ placeholder(item.kode) }}</code>
                </li>
            </ul>
            <EmptyState v-else icon="fire" title="Belum ada alat konversi" description="Tambahkan lewat tombol Edit."/>
        </SectionCard>

        <BaTemplateSetup :project-id="project.id" :spks="spks" :ba-types="baTypes" :deletable="baTemplateDeletable"/>
    </div>
</template>
