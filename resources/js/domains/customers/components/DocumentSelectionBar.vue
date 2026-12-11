<script setup lang="ts">
import { mdiCheckboxMarked, mdiChevronUp, mdiEraser, mdiEye, mdiLayers } from '@mdi/js';
import type { useDocumentSelection } from '@/domains/customers/composables/useDocumentSelection';
import type { DocType } from '@/domains/customers/types/customer';
import { docTypeMeta } from '@/domains/customers/utils/customer-format';

// Floating bar at the bottom while picking customers for document download.

const props = defineProps<{ state: ReturnType<typeof useDocumentSelection>; allowedTypes: DocType[] }>();
const emit = defineEmits<{ selectPage: [] }>();

const { ids, docTypes, allPages, loadingAll, clear, selectAllPages, openPreview } = props.state;

/** Add or remove a document type (the whole row of the menu toggles it). */
function toggleType(type: DocType): void {
    docTypes.value = docTypes.value.includes(type) ? docTypes.value.filter((t) => t !== type) : [...docTypes.value, type];
}
</script>

<template>
    <div class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white/95 p-3 shadow-2xl backdrop-blur-sm lg:left-64">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-2">
            <div class="mr-auto text-sm">
                <span class="font-semibold text-aergas-navy"><i class="fas fa-file-download mr-1"></i>Mode Pilih Dokumen</span>
                <span class="ml-2 text-gray-600"><strong>{{ ids.length }}</strong> customer dipilih</span>
                <span v-if="allPages" class="ml-1 text-xs text-green-700">(Semua Halaman)</span>
            </div>

            <v-menu location="top start" offset="8" :close-on-content-click="false">
                <template #activator="{ props: activator }">
                    <v-btn v-bind="activator" variant="outlined" color="neutral" :append-icon="mdiChevronUp">
                        Pilih Jenis Dokumen
                        <v-badge v-if="docTypes.length" :content="docTypes.length" color="secondary" inline />
                    </v-btn>
                </template>
                <v-list density="compact" min-width="224">
                    <v-list-subheader class="text-xs font-semibold uppercase">Jenis Dokumen</v-list-subheader>
                    <v-list-item v-for="type in allowedTypes" :key="type" @click="toggleType(type)">
                        <template #prepend>
                            <v-checkbox-btn :model-value="docTypes.includes(type)" color="primary" density="compact" class="mr-1 flex-none" />
                        </template>
                        <v-list-item-title><i class="fas mr-2 w-4 text-gray-500" :class="docTypeMeta[type].icon"></i>{{ docTypeMeta[type].label }}</v-list-item-title>
                    </v-list-item>
                </v-list>
            </v-menu>

            <v-btn variant="tonal" color="primary" :prepend-icon="mdiCheckboxMarked" @click="emit('selectPage')">Pilih Halaman Ini</v-btn>
            <v-btn variant="tonal" color="#4f46e5" :prepend-icon="mdiLayers" :loading="loadingAll" @click="selectAllPages">Pilih Semua Halaman</v-btn>
            <v-btn variant="tonal" color="neutral" :prepend-icon="mdiEraser" @click="clear">Bersihkan</v-btn>
            <v-btn color="secondary" variant="flat" :prepend-icon="mdiEye" :disabled="ids.length === 0 || docTypes.length === 0" @click="openPreview">
                Preview {{ ids.length }} Dokumen
            </v-btn>
        </div>
    </div>
</template>
