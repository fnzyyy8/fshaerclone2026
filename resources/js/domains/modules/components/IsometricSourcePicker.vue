<script setup lang="ts">
import type { IsometricSource, IsometricSourceOption } from '@/domains/modules/types/form';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// Choice of where an SK / SR isometric comes from: drawn in the isometric editor
// ("aplikasi", signed digitally), or an uploaded image / scan in the isometric photo
// slot (no digital signature). Only the chosen source is required.
// The default slot holds the upload of that isometric file (shown under the choice),
// so the Upload Foto section keeps only the documentation photos.

defineProps<{
    options: IsometricSourceOption[];
    disabled?: boolean;
    /** Shown under the choices, e.g. when the change is saved. */
    hint?: string;
}>();

const source = defineModel<IsometricSource | null>({ required: true });
</script>

<template>
    <SectionCard title="Sumber Isometrik" icon="drafting-compass" description="Pilih salah satu; sumber lain tidak wajib diisi.">
        <v-radio-group v-model="source" :disabled="disabled" inline hide-details>
            <v-radio v-for="option in options" :key="option.value" :label="option.title" :value="option.value" color="primary" />
        </v-radio-group>
        <v-alert v-if="source && source !== 'aplikasi'" type="info" variant="tonal" density="compact" class="mt-4 text-sm">
            {{ source === 'gambar' ? 'Ambil gambar isometrik dengan kamera' : 'Upload PDF isometrik' }} di bawah ini.
            Isometrik ini tidak memerlukan tanda tangan digital.
        </v-alert>
        <slot />
        <p v-if="hint" class="mt-3 text-xs text-gray-500">{{ hint }}</p>
    </SectionCard>
</template>
