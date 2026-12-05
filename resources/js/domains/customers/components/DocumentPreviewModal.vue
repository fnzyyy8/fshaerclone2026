<script setup lang="ts">
import { ref, watch } from 'vue';
import type { useDocumentSelection } from '@/domains/customers/composables/useDocumentSelection';
import { docTypeMeta } from '@/domains/customers/utils/customer-format';
import CheckboxInput from '@/shared/components/form/CheckboxInput.vue';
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
                    <button type="button" class="text-gray-400 hover:text-gray-600" aria-label="Tutup" @click="preview.open = false">
                        <i class="fas fa-times text-lg"></i>
                    </button>
                </div>
                <div class="mt-3 flex gap-1 overflow-x-auto">
                    <button
                        v-for="type in docTypes"
                        :key="type"
                        type="button"
                        class="rounded-t-lg border-b-2 px-4 py-2 text-sm font-medium whitespace-nowrap"
                        :class="preview.tab === type ? 'border-aergas-orange text-aergas-orange' : 'border-transparent text-gray-500 hover:text-gray-700'"
                        @click="preview.tab = type"
                    >
                        <i class="fas mr-1" :class="docTypeMeta[type].icon"></i>{{ docTypeMeta[type].label }}
                    </button>
                </div>
            </div>
        </template>

        <div class="flex min-h-0 flex-1">
            <aside class="hidden w-56 shrink-0 overflow-y-auto border-r border-gray-200 bg-gray-50 md:block">
                <p class="px-3 py-2 text-xs font-semibold text-gray-500 uppercase">Customer List</p>
                <button
                    v-for="(id, index) in ids"
                    :key="id"
                    type="button"
                    class="block w-full px-3 py-2 text-left text-sm"
                    :class="index === preview.index ? 'bg-aergas-orange/10 font-medium text-aergas-orange' : 'text-gray-700 hover:bg-gray-100'"
                    @click="go(index)"
                >
                    <div class="truncate">{{ selected.get(id)?.nama_pelanggan || id }}</div>
                    <div class="font-mono text-xs text-gray-500">{{ id }}</div>
                </button>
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
                <button type="button" :disabled="preview.index <= 0" class="rounded-lg border px-3 py-1.5 text-sm disabled:opacity-40" @click="go(preview.index - 1)">
                    <i class="fas fa-chevron-left mr-1"></i>Prev
                </button>
                <span class="text-sm text-gray-600">{{ preview.index + 1 }} / {{ ids.length }}</span>
                <button type="button" :disabled="preview.index >= ids.length - 1" class="rounded-lg border px-3 py-1.5 text-sm disabled:opacity-40" @click="go(preview.index + 1)">
                    Next<i class="fas fa-chevron-right ml-1"></i>
                </button>
                <div class="ml-auto flex flex-wrap items-center gap-3">
                    <CheckboxInput v-model="preview.merge" label="Gabung ke 1 PDF" />
                    <button type="button" class="rounded-lg bg-aergas-orange px-4 py-2 text-sm font-medium text-white hover:bg-aergas-orange/90" @click="downloadTab">
                        <i class="fas fa-download mr-1"></i>Download {{ docTypeMeta[preview.tab].label }}
                    </button>
                    <button v-if="docTypes.length > 1" type="button" class="rounded-lg bg-aergas-navy px-4 py-2 text-sm font-medium text-white hover:bg-aergas-navy/90" @click="downloadAll">
                        <i class="fas fa-file-archive mr-1"></i>Download Semua
                    </button>
                </div>
            </div>
        </template>
    </BaseModal>
</template>
