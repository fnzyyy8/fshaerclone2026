<script setup lang="ts">
import { mdiCheckboxMarked, mdiChevronUp, mdiEraser, mdiEye, mdiFileDocumentMultiple, mdiLayers, mdiTune } from '@mdi/js';
import type { useDocumentSelection } from '@/domains/customers/composables/useDocumentSelection';
import type { DocType } from '@/domains/customers/types/customer';
import { docTypeMeta } from '@/domains/customers/utils/customer-format';

// Floating bar at the bottom while picking customers for document download: what is picked on
// the left; the picking menu, the document types, Preview and Download Advance on the right.
// disabled: the list is loading (usePageLoading); the menus and buttons wait for it.

const props = defineProps<{
    state: ReturnType<typeof useDocumentSelection>;
    allowedTypes: DocType[];
    canAdvanced: boolean;
    disabled?: boolean;
}>();
const emit = defineEmits<{ selectPage: []; advanced: [] }>();

const { ids, docTypes, allPages, loadingAll, clear, selectAllPages, openPreview } = props.state;

/** Add or remove a document type (the whole row of the menu toggles it). */
function toggleType(type: DocType): void {
    docTypes.value = docTypes.value.includes(type) ? docTypes.value.filter((t) => t !== type) : [...docTypes.value, type];
}
</script>

<template>
    <div class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white/95 px-4 py-3 shadow-2xl backdrop-blur-sm lg:left-64">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3">
            <div class="text-sm leading-tight">
                <div class="font-semibold text-aergas-navy"><i class="fas fa-file-download mr-1"></i>Mode Pilih Dokumen</div>
                <div class="text-gray-600">
                    <strong>{{ ids.length }}</strong> customer dipilih
                    <span v-if="allPages" class="text-xs text-green-700">(semua halaman)</span>
                </div>
                <div class="text-xs text-gray-400">Hanya customer dengan modul yang sudah di-approve Tracer lalu CGP</div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <v-menu location="top end" offset="8" :disabled="disabled || loadingAll">
                    <template #activator="{ props: activator }">
                        <v-btn
                            v-bind="activator"
                            variant="outlined"
                            color="neutral"
                            :prepend-icon="mdiCheckboxMarked"
                            :append-icon="mdiChevronUp"
                            :loading="loadingAll"
                            :disabled="disabled"
                        >
                            Pilih
                        </v-btn>
                    </template>
                    <v-list density="compact" min-width="208">
                        <v-list-item title="Pilih Halaman Ini" :prepend-icon="mdiCheckboxMarked" @click="emit('selectPage')" />
                        <v-list-item title="Pilih Semua Halaman" :prepend-icon="mdiLayers" @click="selectAllPages" />
                        <v-divider />
                        <v-list-item title="Bersihkan Pilihan" :prepend-icon="mdiEraser" :disabled="ids.length === 0" @click="clear" />
                    </v-list>
                </v-menu>

                <v-menu location="top end" offset="8" :close-on-content-click="false" :disabled="disabled">
                    <template #activator="{ props: activator }">
                        <v-btn
                            v-bind="activator"
                            variant="outlined"
                            color="neutral"
                            :prepend-icon="mdiFileDocumentMultiple"
                            :append-icon="mdiChevronUp"
                            :disabled="disabled"
                        >
                            Jenis Dokumen
                            <v-badge v-if="docTypes.length" :content="docTypes.length" color="secondary" inline />
                        </v-btn>
                    </template>
                    <v-list density="compact" min-width="224">
                        <v-list-item v-for="type in allowedTypes" :key="type" @click="toggleType(type)">
                            <template #prepend>
                                <v-checkbox-btn :model-value="docTypes.includes(type)" color="primary" density="compact" class="mr-1 flex-none" />
                            </template>
                            <v-list-item-title><i class="fas mr-2 w-4 text-gray-500" :class="docTypeMeta[type].icon"></i>{{ docTypeMeta[type].label }}</v-list-item-title>
                        </v-list-item>
                    </v-list>
                </v-menu>

                <v-divider vertical class="mx-1 hidden sm:block" />

                <v-btn variant="tonal" color="secondary" :prepend-icon="mdiEye" :disabled="ids.length === 0 || docTypes.length === 0" @click="openPreview">
                    Preview ({{ ids.length }})
                </v-btn>
                <v-btn v-if="canAdvanced" color="secondary" variant="flat" :prepend-icon="mdiTune" :disabled="ids.length === 0" @click="emit('advanced')">
                    Download Advance
                </v-btn>
            </div>
        </div>
    </div>
</template>
