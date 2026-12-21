<script setup lang="ts">
import { mdiDelete, mdiDotsVertical, mdiDownload, mdiEye, mdiFileWordBox, mdiUpload } from '@mdi/js';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { BaTemplateInfo, BaTypeOption, ProjectDetailSpk } from '@/domains/projects/types/project';
import PdfPreviewModal from '@/shared/components/pdf/PdfPreviewModal.vue';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// BA templates per SPK of a project: one Word file (.docx) per BA type, with
// {{tabel.kolom}} placeholders (App\Support\BaTemplates\BaPlaceholders). The server converts
// it once to PDF; "Contoh" shows it filled with sample data, "Unduh" gives back the docx.
// A template can be deleted until work of its module has started in the project.

const props = defineProps<{
    projectId: number;
    spks: ProjectDetailSpk[];
    baTypes: BaTypeOption[];
    /** Per BA type: false once work of its module has started. */
    deletable: Record<string, boolean>;
}>();

const MAX_BYTES = 5 * 1024 * 1024;
const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

const toast = useToast();
const { confirm } = useConfirm();
const activeSpk = ref<number | null>(props.spks[0]?.id ?? null);
/** "spkId:baType" being uploaded, with its progress in percent. */
const uploading = ref<{ key: string; percent: number } | null>(null);
const preview = ref<{ title: string; subtitle: string; url: string; downloadUrl: string } | null>(null);
const previewOpen = computed({
    get: () => preview.value !== null,
    set: (open: boolean) => {
        if (!open) preview.value = null;
    },
});

const templateOf = (spk: ProjectDetailSpk, baType: string): BaTemplateInfo | undefined => spk.ba_templates[baType];

interface TemplateRow {
    key: string;
    type: BaTypeOption;
    template: BaTemplateInfo | undefined;
}

const columns: DataTableColumn[] = [
    { key: 'type', label: 'Jenis BA', class: 'w-64' },
    { key: 'file', label: 'Template' },
    { key: 'actions', label: 'Aksi', class: 'w-16 text-right' },
];

// One row per BA type of the SPK, shown as a single page.
const rowsOf = (spk: ProjectDetailSpk): TemplateRow[] => props.baTypes.map((type) => ({ key: type.key, type, template: templateOf(spk, type.key) }));
const pageOf = (rows: TemplateRow[]) => ({ data: rows, current_page: 1, per_page: Math.max(rows.length, 1), total: rows.length });

const doneCount = (spk: ProjectDetailSpk) => props.baTypes.filter((type) => templateOf(spk, type.key)).length;

const formatSize = (bytes: number) => (bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`);

const formatDate = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-';

const fileInput = ref<HTMLInputElement | null>(null);
/** Row whose "Upload / Ganti Word" opened the file picker. */
let picking: { spk: ProjectDetailSpk; type: BaTypeOption } | null = null;

function pickFile(spk: ProjectDetailSpk, type: BaTypeOption): void {
    picking = { spk, type };
    fileInput.value?.click();
}

function onFile(event: Event): void {
    if (picking) void upload(picking.spk, picking.type, event);
    picking = null;
}

async function upload(spk: ProjectDetailSpk, baType: BaTypeOption, event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = ''; // the same file can be picked again
    if (!file) {
        return;
    }
    // Only .docx: the old .doc format cannot be read reliably.
    if (file.type !== DOCX_MIME && !file.name.toLowerCase().endsWith('.docx')) {
        toast.error('Template harus berupa file Word (.docx).');
        return;
    }
    if (file.size > MAX_BYTES) {
        toast.error('Ukuran template maksimal 5 MB.');
        return;
    }
    // Replacing deletes the old file on the server (no versions are kept).
    const current = templateOf(spk, baType.key);
    if (
        current &&
        !(await confirm({
            title: `Ganti template ${baType.short_label}?`,
            text: `${current.original_name} akan dihapus dan diganti dengan ${file.name}.`,
            confirmText: 'Ya, Ganti',
            variant: 'danger',
        }))
    ) {
        return;
    }

    const key = `${spk.id}:${baType.key}`;
    router.post(
        `/projects/${props.projectId}/spks/${spk.id}/ba-templates`,
        { ba_type: baType.key, file },
        {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => (uploading.value = { key, percent: 0 }),
            onProgress: (progress) => {
                if (uploading.value && progress?.percentage !== undefined) uploading.value.percent = progress.percentage;
            },
            onError: (errors) => toast.error(errors.file ?? errors.ba_type ?? 'Template gagal diupload.'),
            onFinish: () => (uploading.value = null),
        },
    );
}

function openPreview(spk: ProjectDetailSpk, type: BaTypeOption, template: BaTemplateInfo): void {
    preview.value = {
        title: `Contoh ${type.short_label}`,
        subtitle: `${spk.judul_spk} · ${template.original_name} · diisi data contoh`,
        url: template.preview_url,
        downloadUrl: template.download_url,
    };
}

async function remove(spk: ProjectDetailSpk, baType: BaTypeOption, template: BaTemplateInfo): Promise<void> {
    const ok = await confirm({
        title: `Hapus template ${baType.short_label}?`,
        text: `File template ${baType.short_label} untuk ${spk.judul_spk} akan dihapus permanen.`,
        confirmText: 'Ya, Hapus',
        variant: 'danger',
    });
    if (ok) {
        router.delete(`/projects/${props.projectId}/ba-templates/${template.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <SectionCard title="Template Berita Acara" icon="file-signature" description="Satu file Word (.docx) untuk setiap jenis BA, per SPK">
        <p class="mb-4 text-sm text-gray-600">
            Tulis penanda sesuai database di file Word, mis. <code v-pre>{{calon_pelanggan.nama_pelanggan}}</code> atau
            <code v-pre>{{sk_data.tanggal_instalasi | hari}}</code>. Jumlah alat konversi: <code v-pre>{{konversi.kode}}</code>
            sesuai kartu Alat Konversi. Tombol <strong>Contoh</strong> menampilkan template yang sudah diisi data contoh.
        </p>

        <EmptyState
            v-if="!spks.length"
            icon="file-contract"
            title="Belum ada SPK"
            description="Tambahkan SPK proyek dulu, lalu upload template BA untuk SPK itu."
        >
            <v-btn color="primary" variant="flat" class="mt-3" :href="`/projects/${projectId}/edit`">Tambah SPK</v-btn>
        </EmptyState>

        <template v-else>
            <v-tabs v-model="activeSpk" density="compact" color="primary" class="mb-3 border-b border-gray-200" show-arrows>
                <v-tab v-for="spk in spks" :key="spk.id" :value="spk.id" class="normal-case">
                    {{ spk.judul_spk }}
                    <v-chip size="x-small" class="ml-2" :color="doneCount(spk) === baTypes.length ? 'success' : 'warning'" variant="tonal">
                        {{ doneCount(spk) }}/{{ baTypes.length }}
                    </v-chip>
                </v-tab>
            </v-tabs>

            <template v-for="spk in spks" :key="spk.id">
                <div v-if="spk.id === activeSpk">
                    <p class="mb-3 text-sm text-gray-600">
                        No SPK: <span class="font-medium text-gray-800">{{ spk.nomor_spk || '-' }}</span>
                    </p>

                    <DataTable :columns="columns" :paginator="pageOf(rowsOf(spk))" row-key="key" hide-footer>
                        <template #cell-type="{ row }">
                            <div class="font-medium text-gray-900">{{ row.type.short_label }}</div>
                            <div class="text-xs text-gray-500">{{ row.type.label }}</div>
                        </template>

                        <template #cell-file="{ row }">
                            <div v-if="row.template" class="min-w-0 text-sm text-gray-700">
                                <div class="flex items-center gap-2">
                                    <v-icon :icon="mdiFileWordBox" color="primary" size="20" />
                                    <span class="truncate" :title="row.template.original_name">{{ row.template.original_name }}</span>
                                </div>
                                <div class="mt-0.5 text-xs text-gray-500">
                                    {{ formatSize(row.template.size) }} · {{ formatDate(row.template.uploaded_at) }}
                                    <span v-if="row.template.uploaded_by"> · {{ row.template.uploaded_by }}</span>
                                </div>
                                <details v-if="row.template.placeholders.length" class="mt-1 text-xs text-gray-600">
                                    <summary class="cursor-pointer select-none">{{ row.template.placeholders.length }} penanda ditemukan</summary>
                                    <div class="mt-1.5 flex flex-wrap gap-1">
                                        <code v-for="p in row.template.placeholders" :key="p" class="rounded bg-gray-100 px-1.5 py-0.5">{{ p }}</code>
                                    </div>
                                </details>
                            </div>
                            <v-chip v-else size="small" color="warning" variant="tonal">Belum ada</v-chip>
                            <div v-if="uploading?.key === `${spk.id}:${row.type.key}`" class="mt-2">
                                <v-progress-linear :model-value="uploading.percent" color="primary" rounded height="4" />
                                <p class="mt-1 text-xs text-gray-500">Mengupload dan mengubah ke PDF...</p>
                            </div>
                        </template>

                        <template #cell-actions="{ row }">
                            <div class="flex justify-end">
                                <v-progress-circular v-if="uploading?.key === `${spk.id}:${row.type.key}`" indeterminate size="20" width="2" color="primary" class="m-2" />
                                <v-menu v-else location="bottom end" scroll-strategy="close">
                                    <template #activator="{ props: activator }">
                                        <v-btn
                                            v-bind="activator"
                                            :icon="mdiDotsVertical"
                                            variant="text"
                                            size="small"
                                            density="comfortable"
                                            :aria-label="`Menu template ${row.type.short_label}`"
                                            class="text-gray-500"
                                        />
                                    </template>

                                    <!-- Each item sets one base-color, so its icon and text share it. -->
                                    <v-list density="compact" min-width="200" class="row-menu">
                                        <template v-if="row.template">
                                            <v-list-item title="Contoh" :prepend-icon="mdiEye" base-color="info" @click="openPreview(spk, row.type, row.template)" />
                                            <v-list-item title="Unduh Word" :prepend-icon="mdiDownload" base-color="secondary" :href="row.template.download_url" download />
                                        </template>
                                        <v-list-item
                                            :title="row.template ? 'Ganti Word' : 'Upload Word'"
                                            :prepend-icon="mdiUpload"
                                            base-color="primary"
                                            :disabled="uploading !== null"
                                            @click="pickFile(spk, row.type)"
                                        />
                                        <v-list-item
                                            v-if="row.template"
                                            :title="deletable[row.type.key] ? 'Hapus' : 'Hapus (pekerjaan sudah dimulai)'"
                                            :prepend-icon="mdiDelete"
                                            base-color="error"
                                            :disabled="!deletable[row.type.key]"
                                            @click="remove(spk, row.type, row.template)"
                                        />
                                    </v-list>
                                </v-menu>
                            </div>
                        </template>
                    </DataTable>
                </div>
            </template>
        </template>

        <!-- One file input for every row: the menu closes (and unmounts) before a file is chosen. -->
        <input ref="fileInput" type="file" :accept="`.docx,${DOCX_MIME}`" class="hidden" @change="onFile" />

        <PdfPreviewModal
            v-model:open="previewOpen"
            :title="preview?.title ?? ''"
            :subtitle="preview?.subtitle"
            :src="preview?.url ?? null"
            :download-url="preview?.downloadUrl"
            download-label="Unduh Word"
        />
    </SectionCard>
</template>

<style scoped>
/* Vuetify dims list icons (medium emphasis); keep them as strong as the text. */
.row-menu :deep(.v-list-item__prepend > .v-icon) {
    opacity: 1;
}
</style>
