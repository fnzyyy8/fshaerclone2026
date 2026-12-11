<script setup lang="ts">
import { ref, watch } from 'vue';
import type { useDocumentSelection } from '@/domains/customers/composables/useDocumentSelection';
import { docTypeMeta } from '@/domains/customers/utils/customer-format';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// Tabbed preview of the selected documents, one customer at a time.

const props = defineProps<{ state: ReturnType<typeof useDocumentSelection> }>();
const { preview, previewUrl, ids, selected, docTypes, downloadTab, downloadAll } = props.state;

const loading = ref(true);
watch(previewUrl, () => (loading.value = true));

function go(index: number): void {
    if (index >= 0 && index < ids.value.length) preview.value.index = index;
}
</script>

<template>
    <BaseModal v-model:open="preview.open" size="xl" full-height>
        <template #header>
            <div class="border-b border-gray-200 px-5 pt-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Preview Dokumen</h3>
                        <p class="text-sm text-gray-500">{{ ids.length }} customer dipilih</p>
                    </div>
                    <v-btn aria-label="Tutup" @click="preview.open = false" icon color="neutral" variant="text"><i class="fas fa-times text-lg"></i></v-btn>
                </div>
                <v-tabs v-model="preview.tab" color="secondary" density="compact" class="mt-3">
                    <v-tab v-for="type in docTypes" :key="type" :value="type" class="text-sm">
                        <i class="fas mr-1" :class="docTypeMeta[type].icon"></i>{{ docTypeMeta[type].label }}
                    </v-tab>
                </v-tabs>
            </div>
        </template>

        <div class="flex min-h-0 flex-1">
            <aside class="hidden w-56 shrink-0 overflow-y-auto border-r border-gray-200 bg-gray-50 md:block">
                <p class="px-3 py-2 text-xs font-semibold text-gray-500 uppercase">Customer List</p>
                <v-list density="compact" bg-color="transparent" class="py-0!">
                    <v-list-item
                        v-for="(id, index) in ids"
                        :key="id"
                        :active="index === preview.index"
                        color="secondary"
                        :title="selected.get(id)?.nama_pelanggan || id"
                        :subtitle="id"
                        class="text-sm"
                        @click="go(index)"
                    />
                </v-list>
            </aside>
            <div class="relative min-w-0 flex-1 bg-gray-100">
                <div v-if="loading" class="absolute inset-0 flex items-center justify-center bg-white/70 text-sm text-gray-600">
                    <i class="fas fa-spinner mr-2 animate-spin"></i>Loading PDF...
                </div>
                <iframe v-if="previewUrl" :key="previewUrl" :src="previewUrl" class="h-full w-full" title="Preview dokumen" @load="loading = false"></iframe>
            </div>
        </div>

        <template #footer>
            <div class="flex w-full flex-wrap items-center gap-3">
                <v-btn :disabled="preview.index <= 0" @click="go(preview.index - 1)" size="small" color="neutral" variant="text">
                    <i class="fas fa-chevron-left mr-1"></i>Prev
                </v-btn>
                <span class="text-sm text-gray-600">{{ preview.index + 1 }} / {{ ids.length }}</span>
                <v-btn :disabled="preview.index >= ids.length - 1" @click="go(preview.index + 1)" size="small" color="neutral" variant="text">
                    Next<i class="fas fa-chevron-right ml-1"></i>
                </v-btn>
                <div class="ml-auto flex flex-wrap items-center gap-3">
                    <v-checkbox v-model="preview.merge" label="Gabung ke 1 PDF" color="primary" density="compact" hide-details />
                    <v-btn @click="downloadTab" color="primary" variant="flat">
                        <i class="fas fa-download mr-1"></i>Download {{ docTypeMeta[preview.tab].label }}
                    </v-btn>
                    <v-btn v-if="docTypes.length > 1" @click="downloadAll" color="primary" variant="flat">
                        <i class="fas fa-file-archive mr-1"></i>Download Semua
                    </v-btn>
                </div>
            </div>
        </template>
    </BaseModal>
</template>
