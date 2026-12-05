<script setup lang="ts">
import type { ProjectSpkRow } from '@/domains/projects/types/project';
import FormField from '@/shared/components/form/FormField.vue';
import TextInput from '@/shared/components/form/TextInput.vue';

// One SPK / amendment block of the project form.

defineProps<{ index: number; removable: boolean; errors: Record<string, string | undefined> }>();
defineEmits<{ remove: [] }>();

const spk = defineModel<ProjectSpkRow>({ required: true });

function pickFile(event: Event): void {
    spk.value.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}
</script>

<template>
    <div class="space-y-3 rounded-xl border border-gray-200 bg-slate-50/70 p-4">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold tracking-wide text-aergas-navy uppercase">
                {{ index === 0 ? 'SPK Utama' : `Amandemen #${index}` }}
            </span>
            <button
                type="button"
                :disabled="!removable"
                class="inline-flex items-center gap-1 rounded-lg border border-red-200 bg-red-50 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-40"
                @click="$emit('remove')"
            >
                <i class="fas fa-trash"></i> Hapus
            </button>
        </div>

        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <FormField label="Judul / Tahap SPK" size="sm" :error="errors[`spks.${index}.judul_spk`]">
                <TextInput v-model="spk.judul_spk" size="sm" placeholder="Contoh: SPK Pertama / SPK Amandemen 1" />
            </FormField>
            <FormField label="Nomor SPK" size="sm" :error="errors[`spks.${index}.nomor_spk`]">
                <TextInput v-model="spk.nomor_spk" size="sm" placeholder="Contoh: 001/SPK/PGN/2026" />
            </FormField>
            <FormField label="Keterangan Amandemen / Catatan" size="sm" :error="errors[`spks.${index}.keterangan`]">
                <TextInput v-model="spk.keterangan" size="sm" placeholder="Contoh: Perpanjangan waktu / penambahan volume" />
            </FormField>
            <FormField label="Upload File SPK (PDF / JPG / PNG)" size="sm" :error="errors[`spks.${index}.file`]">
                <input
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-aergas-light-blue file:px-3 file:py-1 file:text-xs file:font-semibold file:text-aergas-navy hover:file:bg-blue-100"
                    @change="pickFile"
                />
                <div
                    v-if="spk.has_file && spk.preview_url"
                    class="mt-1.5 flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs"
                >
                    <a :href="spk.preview_url" target="_blank" rel="noopener" class="truncate font-medium text-aergas-navy hover:underline">
                        <i class="fas fa-file-pdf mr-1 text-red-500"></i>{{ spk.original_name || 'Lihat File SPK' }}
                    </a>
                    <label class="inline-flex shrink-0 cursor-pointer items-center gap-1 text-red-600">
                        <input v-model="spk.remove_file" type="checkbox" class="rounded-sm" />
                        <span>Hapus file</span>
                    </label>
                </div>
            </FormField>
        </div>
    </div>
</template>
