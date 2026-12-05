<script setup lang="ts">
import type { useDocumentSelection } from '@/domains/customers/composables/useDocumentSelection';
import type { DocType } from '@/domains/customers/types/customer';
import { docTypeMeta } from '@/domains/customers/utils/customer-format';
import { useDropdown } from '@/shared/composables/useDropdown';

// Floating bar at the bottom while picking customers for document download.

const props = defineProps<{ state: ReturnType<typeof useDocumentSelection>; allowedTypes: DocType[] }>();
const emit = defineEmits<{ selectPage: [] }>();

const { ids, docTypes, allPages, loadingAll, clear, selectAllPages, openPreview } = props.state;
const { open, root } = useDropdown();

const button = 'inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium disabled:opacity-50';
</script>

<template>
    <div class="fixed inset-x-0 bottom-0 z-40 border-t border-gray-200 bg-white/95 p-3 shadow-2xl backdrop-blur-sm lg:left-64">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-2">
            <div class="mr-auto text-sm">
                <span class="font-semibold text-aergas-navy"><i class="fas fa-file-download mr-1"></i>Mode Pilih Dokumen</span>
                <span class="ml-2 text-gray-600"><strong>{{ ids.length }}</strong> customer dipilih</span>
                <span v-if="allPages" class="ml-1 text-xs text-green-700">(Semua Halaman)</span>
            </div>

            <div ref="root" class="relative">
                <button type="button" :class="[button, 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50']" @click="open = !open">
                    Pilih Jenis Dokumen
                    <span v-if="docTypes.length" class="rounded-full bg-aergas-orange px-2 text-xs text-white">{{ docTypes.length }}</span>
                    <i class="fas fa-chevron-up text-xs"></i>
                </button>
                <div v-if="open" class="absolute bottom-full left-0 mb-2 w-56 rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
                    <div class="px-3 py-1 text-xs font-semibold text-gray-500 uppercase">Jenis Dokumen</div>
                    <label v-for="type in allowedTypes" :key="type" class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm hover:bg-gray-50">
                        <input v-model="docTypes" type="checkbox" :value="type" class="rounded-sm text-aergas-orange" />
                        <i class="fas w-4 text-gray-500" :class="docTypeMeta[type].icon"></i>{{ docTypeMeta[type].label }}
                    </label>
                </div>
            </div>

            <button type="button" :class="[button, 'bg-blue-50 text-blue-700 hover:bg-blue-100']" @click="emit('selectPage')">
                <i class="fas fa-check-square"></i>Pilih Halaman Ini
            </button>
            <button type="button" :disabled="loadingAll" :class="[button, 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100']" @click="selectAllPages">
                <i class="fas" :class="loadingAll ? 'fa-spinner animate-spin' : 'fa-layer-group'"></i>{{ loadingAll ? 'Memuat...' : 'Pilih Semua Halaman' }}
            </button>
            <button type="button" :class="[button, 'bg-gray-100 text-gray-700 hover:bg-gray-200']" @click="clear">
                <i class="fas fa-eraser"></i>Bersihkan
            </button>
            <button
                type="button"
                :disabled="ids.length === 0 || docTypes.length === 0"
                :class="[button, 'bg-aergas-orange text-white hover:bg-aergas-orange/90']"
                @click="openPreview"
            >
                <i class="fas fa-eye"></i>Preview {{ ids.length }} Dokumen
            </button>
        </div>
    </div>
</template>
