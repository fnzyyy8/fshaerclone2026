<script setup lang="ts">
import { mdiDownload } from '@mdi/js';
import { computed, ref, watch } from 'vue';
import { postDownload } from '@/domains/customers/composables/useDocumentSelection';
import { fetchDownloadAvailability } from '@/domains/customers/services/customerApi';
import type { DocType, PhotoDownloadOption } from '@/domains/customers/types/customer';
import { docTypeMeta } from '@/domains/customers/utils/customer-format';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// "Download Advance" of the selected customers (CustomerDownloadService): documents, photos,
// isometric scans and a data Excel, arranged per customer or per kind, as separate files in a
// ZIP or merged into PDFs. Only modules approved by Tracer then CGP are included (server side);
// a choice none of the chosen customers has is greyed out (POST /customers/documents/availability).

const props = defineProps<{ ids: string[]; docTypes: DocType[]; photoOptions: PhotoDownloadOption[] }>();
const open = defineModel<boolean>('open', { required: true });

const pickedDocs = ref<DocType[]>([]);
const pickedPhotos = ref<string[]>([]);
const excel = ref(false);
const layout = ref<'customer' | 'type'>('customer');
const merge = ref(false);

const photoGroups = computed(() => props.photoOptions.map((m) => ({ ...m, photos: m.slots.filter((s) => !s.isometric) })));
const isometricSlots = computed(() => props.photoOptions.flatMap((m) => m.slots.filter((s) => s.isometric)));
// Per document / photo key: how many chosen customers have it; null while loading.
const counts = ref<{ docs: Record<string, number>; photos: Record<string, number> } | null>(null);
const loading = ref(false);

watch(open, async (isOpen) => {
    if (!isOpen) return;
    loading.value = true;
    counts.value = null;
    const result = await fetchDownloadAvailability(props.ids);
    counts.value = { docs: result.docs ?? {}, photos: result.photos ?? {} };
    loading.value = false;
    // Keep only what is available.
    pickedDocs.value = props.docTypes.filter((t) => docCount(t) > 0);
    pickedPhotos.value = pickedPhotos.value.filter((k) => photoCount(k) > 0);
});

const docCount = (type: string) => counts.value?.docs[type] ?? 0;
const photoCount = (key: string) => counts.value?.photos[key] ?? 0;
const withCount = (label: string, n: number) => (counts.value ? `${label} (${n})` : label);

const hasChoice = computed(() => pickedDocs.value.length > 0 || pickedPhotos.value.length > 0 || excel.value);

function toggleGroup(all: string[], checked: boolean): void {
    const keys = all.filter((k) => photoCount(k) > 0);
    const rest = pickedPhotos.value.filter((k) => !keys.includes(k));
    pickedPhotos.value = checked ? [...rest, ...keys] : rest;
}

function allPicked(all: string[]): boolean {
    const keys = all.filter((k) => photoCount(k) > 0);
    return keys.length > 0 && keys.every((k) => pickedPhotos.value.includes(k));
}

function download(): void {
    if (!hasChoice.value || props.ids.length === 0) return;
    postDownload('/customers/documents/advanced-download', {
        'ids[]': props.ids,
        'doc_types[]': pickedDocs.value,
        'photos[]': pickedPhotos.value,
        excel: [excel.value ? '1' : '0'],
        layout: [layout.value],
        merge: [merge.value ? '1' : '0'],
    });
    open.value = false;
}
</script>

<template>
    <BaseModal v-model:open="open" title="Download Advance" size="lg">
        <div class="space-y-5 p-5 text-sm">
            <p class="text-gray-600">
                <strong>{{ ids.length }}</strong> customer dipilih. Dokumen dan foto hanya ikut bila modulnya sudah di-approve Tracer lalu CGP;
                pilihan yang belum ada di customer terpilih tidak bisa dicentang. Angka = jumlah customer yang memilikinya.
            </p>
            <v-progress-linear v-if="loading" indeterminate color="secondary" />

            <section v-if="docTypes.length">
                <h4 class="mb-1 font-semibold text-gray-800">Dokumen</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2">
                    <v-checkbox
                        v-for="type in docTypes"
                        :key="type"
                        v-model="pickedDocs"
                        :value="type"
                        :label="withCount(docTypeMeta[type].label, docCount(type))"
                        :disabled="docCount(type) === 0"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </div>
            </section>

            <section v-for="group in photoGroups" :key="group.module">
                <div class="mb-1 flex items-center justify-between">
                    <h4 class="font-semibold text-gray-800">Foto {{ group.label }}</h4>
                    <v-checkbox
                        :model-value="allPicked(group.photos.map((s) => s.key))"
                        label="Semua"
                        :disabled="group.photos.every((s) => photoCount(s.key) === 0)"
                        density="compact"
                        hide-details
                        color="primary"
                        class="flex-none"
                        @update:model-value="(checked) => toggleGroup(group.photos.map((s) => s.key), !!checked)"
                    />
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2">
                    <v-checkbox
                        v-for="slot in group.photos"
                        :key="slot.key"
                        v-model="pickedPhotos"
                        :value="slot.key"
                        :label="withCount(slot.label, photoCount(slot.key))"
                        :disabled="photoCount(slot.key) === 0"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </div>
            </section>

            <section v-if="isometricSlots.length">
                <h4 class="mb-1 font-semibold text-gray-800">Scan / Gambar Isometrik</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2">
                    <v-checkbox
                        v-for="slot in isometricSlots"
                        :key="slot.key"
                        v-model="pickedPhotos"
                        :value="slot.key"
                        :label="withCount(slot.label, photoCount(slot.key))"
                        :disabled="photoCount(slot.key) === 0"
                        density="compact"
                        hide-details
                        color="primary"
                    />
                </div>
            </section>

            <section>
                <h4 class="mb-1 font-semibold text-gray-800">Lainnya</h4>
                <v-checkbox v-model="excel" label="Data pelanggan (Excel)" density="compact" hide-details color="primary" />
            </section>

            <section class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <h4 class="mb-1 font-semibold text-gray-800">Susunan</h4>
                    <v-radio-group v-model="layout" density="compact" hide-details>
                        <v-radio value="customer" label="Per pelanggan (folder ID Reff - Nama)" color="primary" />
                        <v-radio value="type" label="Per jenis dokumen/foto" color="primary" />
                    </v-radio-group>
                </div>
                <div>
                    <h4 class="mb-1 font-semibold text-gray-800">Format</h4>
                    <v-radio-group v-model="merge" density="compact" hide-details>
                        <v-radio :value="false" label="File terpisah (ZIP)" color="primary" />
                        <v-radio :value="true" :label="layout === 'customer' ? 'Gabung PDF: 1 file per pelanggan' : 'Gabung PDF: 1 file per jenis'" color="primary" />
                    </v-radio-group>
                </div>
            </section>
        </div>

        <template #footer>
            <div class="flex justify-end gap-2">
                <v-btn variant="text" color="neutral" @click="open = false">Batal</v-btn>
                <v-btn color="secondary" variant="flat" :prepend-icon="mdiDownload" :disabled="!hasChoice || ids.length === 0" @click="download">Download</v-btn>
            </div>
        </template>
    </BaseModal>
</template>
