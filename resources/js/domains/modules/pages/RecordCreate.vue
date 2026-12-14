<script setup lang="ts">
import { mdiContentSave } from '@mdi/js';
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import CustomerLookup from '@/domains/modules/components/CustomerLookup.vue';
import IsometricEditor from '@/domains/modules/components/IsometricEditor.vue';
import MaterialFields from '@/domains/modules/components/MaterialFields.vue';
import { storeRecord, uploadDraftPhoto } from '@/domains/modules/services/moduleFormApi';
import type { FormModule, IsometricSettings, MaterialField, PhotoSlot, ReffCustomer } from '@/domains/modules/types/form';
import { applyBom, errorLines, isMaterialComplete, listBackUrl, materialValues } from '@/domains/modules/utils/module-form';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import PhotoUploadField from '@/shared/components/photo/PhotoUploadField.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import { useToast } from '@/shared/composables/useToast';

// Create page of an input module: /sk/create, /sr/create, /gas-in/create (was
// sk|sr|gas-in/create.blade.php). Saves through the JSON store endpoint, then uploads
// the picked photos as drafts and opens the new record.

const props = defineProps<{
    module: FormModule;
    materials: MaterialField[];
    photo_slots: PhotoSlot[];
    reff_id: string;
    isometric: IsometricSettings | null;
    tapping_options: string[];
}>();

const page = usePage();
const toast = useToast();
const label = props.module.label;
const isSr = props.module.key === 'sr';
const isGasIn = props.module.key === 'gas_in';

setLayoutProps({ title: `Buat ${label}` });

const backUrl = listBackUrl(props.module.key, props.module.index_url);
const officer = page.props.auth.user?.name ?? '-';

const reff = ref(props.reff_id);
const customer = ref<ReffCustomer | null>(null);
const date = ref('');
const notes = ref('');
const values = reactive(materialValues(props.materials));
const sr = reactive({ jenis_tapping: '', no_seri_mgrt: '', merk_brand_mgrt: '', nama_operator: '' });
const files = reactive<Record<string, File | null>>(Object.fromEntries(props.photo_slots.map((s) => [s.field, null])));
const uploadStatus = reactive<Record<string, string>>({});
const submitting = ref(false);

const hasCustomer = computed(() => !!customer.value && !!reff.value);
const cancelled = computed(() => customer.value?.status === 'batal');
const materialComplete = computed(() => isMaterialComplete(props.materials, values));
const canSubmit = computed(
    () => !submitting.value && hasCustomer.value && !!date.value && materialComplete.value && !cancelled.value && (!isSr || (!!sr.no_seri_mgrt.trim() && !!sr.nama_operator.trim())),
);

function onBom(totals: Record<string, number>): void {
    applyBom(props.materials, values, totals);
}

function payload(): Record<string, unknown> {
    const data: Record<string, unknown> = { reff_id_pelanggan: reff.value, [props.module.date_field]: date.value };
    if (notes.value) data.notes = notes.value;
    for (const [field, value] of Object.entries(values)) {
        if (value !== '' && value !== null) data[field] = value;
    }
    if (isSr) {
        for (const [field, value] of Object.entries(sr)) {
            if (value) data[field] = value;
        }
    }
    return data;
}

async function uploadPhotos(recordUrl: string): Promise<void> {
    for (const slot of props.photo_slots) {
        const file = files[slot.field];
        if (!file) continue;
        const result = await uploadDraftPhoto(recordUrl, slot.field, file);
        uploadStatus[slot.field] = result.success ? '✓ Uploaded' : '✗ Upload gagal';
    }
}

async function submit(): Promise<void> {
    if (!canSubmit.value) return;
    submitting.value = true;

    const result = await storeRecord(props.module.store_url, payload());
    const id = result.data?.id;
    if (!result.success || !id) {
        submitting.value = false;
        const details = errorLines(result.errors);
        const message = result.success ? `${label} berhasil dibuat tapi ID tidak ditemukan` : result.message || `Gagal menyimpan ${label}`;
        toast.error(`Gagal menyimpan ${label}: ${[message, ...details].join(' ')}`);
        return;
    }

    const recordUrl = `${props.module.index_url}/${id}`;
    await uploadPhotos(recordUrl);
    toast.success(`${label} berhasil dibuat dan foto diupload!`);
    router.visit(recordUrl);
}
</script>

<template>
    <Head :title="`Buat ${label}`" />

    <div class="space-y-6">
        <PageHeader :title="`Buat ${label}`" subtitle="Masukkan Reference ID untuk auto-fill data customer" :back-url="backUrl" />

        <form class="space-y-6" @submit.prevent="submit">
            <SectionCard title="Informasi Customer" icon="user">
                <CustomerLookup v-model:reff="reff" v-model:customer="customer" :url-template="module.validate_reff_url" :module-label="label" />
            </SectionCard>

            <SectionCard :title="isGasIn ? 'Informasi Gas In' : `Informasi Instalasi ${label}`" :icon="isGasIn ? 'gas-pump' : 'wrench'">
                <div class="grid grid-cols-1 gap-x-6 gap-y-5 md:grid-cols-2">
                    <v-text-field :label="`Nama Petugas ${label}`" :model-value="officer" readonly />
                    <DatePickerField v-model="date" :label="`${module.date_label} *`" />

                    <template v-if="isSr">
                        <div>
                            <v-select
                                v-model="sr.jenis_tapping"
                                :items="tapping_options"
                                label="Jenis Tapping"
                                placeholder="Pilih Jenis Tapping"
                                clearable
                            />
                            <div v-if="sr.jenis_tapping" class="mt-2 rounded-sm border bg-gray-50 p-2">
                                <div class="mb-1 text-xs text-gray-500">Preview Jenis Tapping:</div>
                                <div class="flex h-20 w-full items-center justify-center rounded-sm bg-gray-200 text-xs text-gray-600">Tapping {{ sr.jenis_tapping }}</div>
                                <div class="mt-1 text-xs text-gray-500">Pastikan foto jenis tapping sesuai dengan pilihan ini</div>
                            </div>
                        </div>
                        <v-text-field v-model="sr.no_seri_mgrt" label="No Seri MGRT *" placeholder="Masukkan nomor seri MGRT" maxlength="50" />
                        <v-text-field v-model="sr.merk_brand_mgrt" label="Merk/Brand MGRT" placeholder="Masukkan merk/brand MGRT (opsional)" maxlength="50" />
                        <v-text-field v-model="sr.nama_operator" label="Nama Operator *" placeholder="Nama operator yang memasang SR" maxlength="100" />
                    </template>

                    <v-textarea
                        v-model="notes"
                        label="Catatan"
                        rows="3"
                        auto-grow
                        :placeholder="isGasIn ? 'Catatan Gas In atau keterangan (opsional)' : 'Catatan atau keterangan (opsional)'"
                        class="md:col-span-2"
                    />
                </div>
            </SectionCard>

            <IsometricEditor v-if="isometric && !isGasIn" :module="isSr ? 'sr' : 'sk'" :reff-id="customer ? reff : ''" :settings="isometric" @materials="onBom" />

            <SectionCard v-if="materials.length" :title="`Daftar Material ${label}`" icon="clipboard-list">
                <template #actions>
                    <v-chip color="orange" variant="tonal" size="small">Otomatis dari Isometrik (Dapat Diedit)</v-chip>
                </template>
                <MaterialFields :materials="materials" :values="values" />
                <v-alert type="warning" variant="tonal" density="compact" class="mt-4 text-sm" title="Catatan Material:">
                    <ul class="space-y-1">
                        <li>• Semua field bertanda (*) wajib diisi</li>
                        <li v-if="!isSr">• Field Tee 1/2" bersifat opsional</li>
                        <li>• Material harus sesuai dengan gambar isometrik {{ label }}</li>
                        <li>• Pastikan quantity sudah benar sebelum submit</li>
                    </ul>
                </v-alert>
            </SectionCard>

            <SectionCard :title="isGasIn ? 'Upload Foto Gas In' : 'Upload Foto'" icon="camera">
                <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <div v-for="slot in photo_slots" :key="slot.field">
                        <PhotoUploadField v-model="files[slot.field]" :label="slot.label" :field="slot.field" :accept="slot.accept" :disabled="!hasCustomer" />
                        <div v-if="uploadStatus[slot.field] || files[slot.field]" class="mt-2 rounded-sm bg-blue-100 p-2 text-xs">
                            {{ uploadStatus[slot.field] || 'File siap untuk diupload' }}
                        </div>
                    </div>
                </div>
                <v-alert type="info" variant="tonal" density="compact" class="mt-4 text-sm" title="Catatan Upload:">
                    <ul class="space-y-1">
                        <li>• Format: JPG/PNG/WEBP untuk foto, PDF untuk {{ isGasIn ? 'Berita Acara' : 'dokumen Isometrik' }}</li>
                        <li>• Maksimal 35 MB per file</li>
                        <li>• Foto akan disimpan sebagai draft dan direview tracer saat proses approval</li>
                        <li>• Pastikan foto sudah jelas dan sesuai dengan yang diminta</li>
                    </ul>
                </v-alert>
            </SectionCard>

            <v-alert v-if="materials.length && !materialComplete" type="warning" variant="tonal" title="Perhatian!">
                Data material belum lengkap. Pastikan semua field bertanda (*) sudah diisi.
            </v-alert>

            <div class="flex justify-end gap-3">
                <v-btn variant="tonal" :href="backUrl" @click.prevent="router.visit(backUrl)">Batal</v-btn>
                <v-btn type="submit" color="primary" variant="flat" :prepend-icon="mdiContentSave" :loading="submitting" :disabled="!canSubmit">Simpan</v-btn>
            </div>
        </form>
    </div>
</template>
