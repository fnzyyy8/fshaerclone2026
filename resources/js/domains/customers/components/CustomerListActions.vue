<script setup lang="ts">
import type { CustomerPermissions } from '@/domains/customers/types/customer';
import { useDropdown } from '@/shared/composables/useDropdown';

// "Aksi" menu and "Tambah Calon Pelanggan" button of the customers list header.

const props = defineProps<{ can: CustomerPermissions; selecting: boolean }>();
const emit = defineEmits<{ documents: []; sync: []; export: [] }>();

const { open, root } = useDropdown();
const hasMenu = props.can.docTypes.length > 0 || props.can.sync || props.can.export || props.can.import;

const item = 'flex w-full items-center gap-3 px-4 py-2.5 text-left text-sm text-gray-700 hover:bg-gray-100';

function pick(event: 'documents' | 'sync' | 'export'): void {
    open.value = false;
    if (event === 'documents') emit('documents');
    else if (event === 'sync') emit('sync');
    else emit('export');
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <button
            v-if="selecting"
            type="button"
            class="inline-flex items-center gap-2 rounded-lg bg-gray-100 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-200"
            @click="emit('documents')"
        >
            <i class="fas fa-times"></i><span>Batal</span>
        </button>

        <div v-if="hasMenu" ref="root" class="relative">
            <button
                type="button"
                aria-haspopup="true"
                :aria-expanded="open"
                class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                @click="open = !open"
            >
                <i class="fas fa-ellipsis-v"></i><span>Aksi</span><i class="fas fa-chevron-down text-xs"></i>
            </button>
            <div v-if="open" role="menu" class="absolute right-0 z-30 mt-2 w-56 overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
                <button v-if="can.docTypes.length && !selecting" type="button" role="menuitem" :class="item" @click="pick('documents')">
                    <i class="fas fa-file-download w-4 text-aergas-navy"></i>Download Dokumen
                </button>
                <button v-if="can.sync" type="button" role="menuitem" :class="item" @click="pick('sync')">
                    <i class="fas fa-sync-alt w-4 text-blue-600"></i>Konfigurasi
                </button>
                <button v-if="can.export" type="button" role="menuitem" :class="item" @click="pick('export')">
                    <i class="fas fa-file-excel w-4 text-green-600"></i>Export
                </button>
                <a v-if="can.import" href="/imports/calon-pelanggan" role="menuitem" :class="item">
                    <i class="fas fa-file-import w-4 text-purple-600"></i>Import Excel
                </a>
            </div>
        </div>

        <a
            v-if="can.create"
            href="/customers/create"
            class="inline-flex items-center gap-2 rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-2 text-sm font-medium text-white hover:shadow-lg"
        >
            <i class="fas fa-plus"></i><span>Tambah Calon Pelanggan</span>
        </a>
    </div>
</template>
