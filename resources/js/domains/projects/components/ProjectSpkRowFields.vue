<script setup lang="ts">
import { mdiDelete } from '@mdi/js';
import type { ProjectSpkRow } from '@/domains/projects/types/project';
import PhotoUploadField from '@/shared/components/photo/PhotoUploadField.vue';
import { pdfTabUrl } from '@/shared/utils/pdf-tab';

// One SPK / amendment block of the project form.

defineProps<{ index: number; removable: boolean; errors: Record<string, string | undefined> }>();
defineEmits<{ remove: [] }>();

const spk = defineModel<ProjectSpkRow>({ required: true });
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="space-y-3 bg-slate-50/70! p-4!">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold tracking-wide text-aergas-navy uppercase">
                {{ index === 0 ? 'SPK Utama' : `Amandemen #${index}` }}
            </span>
            <v-btn variant="tonal" color="error" size="small" :prepend-icon="mdiDelete" :disabled="!removable" @click="$emit('remove')">Hapus</v-btn>
        </div>

        <div class="grid grid-cols-1 items-start gap-3 md:grid-cols-2">
            <v-text-field
                v-model="spk.judul_spk"
                label="Judul / Tahap SPK"
                placeholder="Contoh: SPK Pertama / SPK Amandemen 1"
                :error-messages="errors[`spks.${index}.judul_spk`]"
            />
            <v-text-field
                v-model="spk.nomor_spk"
                label="Nomor SPK"
                placeholder="Contoh: 001/SPK/PGN/2026"
                :error-messages="errors[`spks.${index}.nomor_spk`]"
            />
            <v-text-field
                v-model="spk.keterangan"
                class="md:col-span-2"
                label="Keterangan Amandemen / Catatan"
                placeholder="Contoh: Perpanjangan waktu / penambahan volume"
                :error-messages="errors[`spks.${index}.keterangan`]"
            />
            <div class="md:col-span-2">
                <PhotoUploadField
                    v-model="spk.file"
                    label="Upload File SPK (PDF / JPG / PNG)"
                    :field="`spk_${index}`"
                    :accept="['application/pdf', 'image/jpeg', 'image/png']"
                    :max-size-mb="10"
                    hint="Maksimal 10 MB"
                    compact
                    :error-messages="errors[`spks.${index}.file`]"
                />
                <div v-if="spk.has_file && spk.preview_url" class="mt-1.5 flex items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs">
                    <v-btn :href="pdfTabUrl(spk.preview_url)" target="_blank" rel="noopener" variant="text" size="small" color="primary" class="min-w-0 px-1!">
                        <i class="fas fa-file-pdf mr-1 text-red-500"></i><span class="truncate">{{ spk.original_name || 'Lihat File SPK' }}</span>
                    </v-btn>
                    <v-checkbox v-model="spk.remove_file" label="Hapus file" color="error" base-color="error" density="compact" hide-details class="flex-none text-red-600" />
                </div>
            </div>
        </div>
    </v-card>
</template>
