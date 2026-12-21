<script setup lang="ts">
import { mdiContentSave } from '@mdi/js';
import { Head, router, setLayoutProps, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import ConversionFields from '@/domains/modules/components/ConversionFields.vue';
import CustomerLookup from '@/domains/modules/components/CustomerLookup.vue';
import IsometricEditor from '@/domains/modules/components/IsometricEditor.vue';
import IsometricSourcePicker from '@/domains/modules/components/IsometricSourcePicker.vue';
import GasInMeterFields from '@/domains/modules/components/GasInMeterFields.vue';
import MaterialFields from '@/domains/modules/components/MaterialFields.vue';
import PneumaticFields from '@/domains/modules/components/PneumaticFields.vue';
import { storeRecord, uploadDraftPhoto } from '@/domains/modules/services/moduleFormApi';
import type { ConversionValues, FormModule, GasInMeterValues, IsometricSettings, IsometricSource, IsometricSourceOption, MaterialField, PhotoSlot, PneumaticValues, ReffCustomer } from '@/domains/modules/types/form';
import { applyBom, canRemovePhotos, conversionPayload, conversionValues, errorLines, isCameraOnlySlot, isMaterialComplete, ISOMETRIC_SLOT, listBackUrl, materialValues, slotForSource } from '@/domains/modules/utils/module-form';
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
    isometric_sources: IsometricSourceOption[];
    tapping_options: string[];
}>();

const page = usePage();
const canRemove = canRemovePhotos(page.props.auth.user?.roles);
const toast = useToast();
const label = props.module.label;
const isSr = props.module.key === 'sr';
const isGasIn = props.module.key === 'gas_in';

setLayoutProps({ title: `Buat ${label}` });

const backUrl = listBackUrl(props.module.key, props.module.index_url);
const officer = page.props.auth.user?.name ?? '-';

const reff = ref(props.reff_id);
const customer = ref<ReffCustomer | null>(null);
// Super admin only (validate-reff sends the accounts of the customer's project): the officer
// may be another account of that project. Empty = the super admin. Others are always the officer.
const createdBy = ref<number | null>(null);
const officerOptions = computed(() => (customer.value?.officers ?? []).map((u) => ({ value: u.id, title: u.name })));
const date = ref('');
const notes = ref('');
const values = reactive(materialValues(props.materials));
const sr = reactive({ jenis_tapping: '', no_seri_mgrt: '', merk_brand_mgrt: '', nama_operator: '' });
const meter = ref<GasInMeterValues>({ awal_kalibrasi: '', stand_meter_awal: '', tekanan: '', suhu: '' });
const pneumatic = ref<PneumaticValues>({ tekanan_uji: '', holding_time: '' });
const pneumaticComplete = computed(() => isGasIn || (pneumatic.value.tekanan_uji !== '' && pneumatic.value.holding_time !== ''));
const files = reactive<Record<string, File | null>>(Object.fromEntries(props.photo_slots.map((s) => [s.field, null])));
const uploadStatus = reactive<Record<string, string>>({});
// SK: conversion appliances of the customer's project (from validate-reff), empty for another customer.
const conversionItems = computed(() => (props.module.key === 'sk' ? (customer.value?.conversion_items ?? []) : []));
const konversi = ref<ConversionValues>({});
watch(conversionItems, (items) => {
    konversi.value = conversionValues(items);
});
const submitting = ref(false);
const isoSource = ref<IsometricSource | null>(props.isometric_sources.length ? 'aplikasi' : null);
const slots = computed(() => props.photo_slots.map((slot) => slotForSource(slot, isoSource.value)));
// The isometric file is picked in the Sumber Isometrik card (gambar / scan only);
// Upload Foto shows the documentation photos.
const isoSlot = computed(() => (isoSource.value === 'gambar' || isoSource.value === 'scan' ? slots.value.find((s) => s.field === ISOMETRIC_SLOT) : undefined));
const photoSlots = computed(() => slots.value.filter((s) => s.field !== ISOMETRIC_SLOT));
// A file picked for another source must not be uploaded (the server checks it against the source).
watch(isoSource, () => {
    if (ISOMETRIC_SLOT in files) files[ISOMETRIC_SLOT] = null;
});

const hasCustomer = computed(() => !!customer.value && !!reff.value);
const cancelled = computed(() => customer.value?.status === 'batal');
const materialComplete = computed(() => isMaterialComplete(props.materials, values));
const canSubmit = computed(
    () => !submitting.value && hasCustomer.value && !!date.value && materialComplete.value && pneumaticComplete.value && !cancelled.value && (!isSr || (!!sr.no_seri_mgrt.trim() && !!sr.nama_operator.trim())),
);

function onBom(totals: Record<string, number>): void {
    applyBom(props.materials, values, totals);
}

function payload(): Record<string, unknown> {
    const data: Record<string, unknown> = { reff_id_pelanggan: reff.value, [props.module.date_field]: date.value };
    if (notes.value) data.notes = notes.value;
    if (isoSource.value) data.isometric_source = isoSource.value;
    for (const [field, value] of Object.entries(values)) {
        if (value !== '' && value !== null) data[field] = value;
    }
    if (isSr) {
        for (const [field, value] of Object.entries(sr)) {
            if (value) data[field] = value;
        }
    }
    if (isGasIn) {
        for (const [field, value] of Object.entries(meter.value)) {
            if (value !== '' && value !== null) data[field] = value;
        }
    } else {
        Object.assign(data, pneumatic.value);
    }
    if (customer.value?.officers && createdBy.value) data.created_by = createdBy.value;
    if (conversionItems.value.length) data.konversi = conversionPayload(conversionItems.value, konversi.value);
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
                <CustomerLookup v-model:reff="reff" v-model:customer="customer" :url-template="module.validate_reff_url" :module-label="label" :module-key="module.key" />
            </SectionCard>

            <SectionCard :title="isGasIn ? 'Informasi Gas In' : `Informasi Instalasi ${label}`" :icon="isGasIn ? 'gas-pump' : 'wrench'">
                <div class="grid grid-cols-1 items-start gap-x-6 gap-y-5 md:grid-cols-2">
                    <v-autocomplete
                        v-if="customer?.officers"
                        v-model="createdBy"
                        :items="officerOptions"
                        :label="`Nama Petugas ${label}`"
                        :placeholder="`${officer} (akun sendiri)`"
                        persistent-placeholder
                        clearable
                        no-data-text="Belum ada akun yang terhubung ke proyek ini"
                    />
                    <v-text-field v-else :label="`Nama Petugas ${label}`" :model-value="officer" readonly />
                    <DatePickerField v-model="date" :label="`${module.date_label} *`" :max="module.max_date" />

                    <template v-if="isSr">
                        <v-select
                            v-model="sr.jenis_tapping"
                            :items="tapping_options"
                            label="Jenis Tapping"
                            placeholder="Pilih Jenis Tapping"
                            clearable
                        />
                        <v-text-field v-model="sr.no_seri_mgrt" label="No Seri MGRT *" placeholder="Masukkan nomor seri MGRT" maxlength="50" />
                        <v-text-field v-model="sr.merk_brand_mgrt" label="Merk/Brand MGRT" placeholder="Masukkan merk/brand MGRT (opsional)" maxlength="50" />
                        <v-text-field v-model="sr.nama_operator" label="Nama Operator *" placeholder="Nama operator yang memasang SR" maxlength="100" />

                        <!-- Preview of the chosen tapping on a row of its own, under the SR fields. -->
                        <div v-if="sr.jenis_tapping" class="rounded-lg border border-gray-200 bg-gray-50 p-3 md:col-span-2">
                            <div class="mb-2 text-xs font-medium text-gray-500">Preview Jenis Tapping</div>
                            <div class="flex h-24 items-center justify-center rounded-md bg-gray-200 text-sm font-semibold text-gray-700">Tapping {{ sr.jenis_tapping }}</div>
                            <div class="mt-2 text-xs text-gray-500">Pastikan foto jenis tapping sesuai dengan pilihan ini</div>
                        </div>
                    </template>

                    <GasInMeterFields v-if="isGasIn" v-model="meter" />
                    <PneumaticFields v-else v-model="pneumatic" />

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

            <IsometricSourcePicker v-if="isometric_sources.length" v-model="isoSource" :options="isometric_sources">
                <div v-if="isoSlot" class="mt-4 max-w-xl">
                    <PhotoUploadField
                        v-model="files[isoSlot.field]"
                        :label="isoSlot.label"
                        :field="isoSlot.field"
                        :accept="isoSlot.accept"
                        :camera-only="isCameraOnlySlot(isoSlot)"
                        :stamp="!isoSlot.plainCamera"
                        :disabled="!hasCustomer"
                        :clearable="canRemove"
                    />
                    <div v-if="uploadStatus[isoSlot.field] || files[isoSlot.field]" class="mt-2 rounded-sm bg-blue-100 p-2 text-xs">
                        {{ uploadStatus[isoSlot.field] || 'File siap untuk diupload' }}
                    </div>
                </div>
            </IsometricSourcePicker>

            <IsometricEditor v-if="isometric && !isGasIn && isoSource === 'aplikasi'" :module="isSr ? 'sr' : 'sk'" :reff-id="customer ? reff : ''" :settings="isometric" @materials="onBom" />

            <SectionCard v-if="materials.length" :title="`Daftar Material ${label}`" icon="clipboard-list">
                <template v-if="isoSource === 'aplikasi'" #actions>
                    <v-chip color="orange" variant="tonal" size="small">Otomatis dari Isometrik (Dapat Diedit)</v-chip>
                </template>
                <MaterialFields :materials="materials" :values="values" />
            </SectionCard>

            <SectionCard
                v-if="conversionItems.length"
                title="Alat Konversi"
                icon="fire"
                description="Jumlah alat gas yang dikonversi di rumah pelanggan. Kosongkan jika tidak ada."
            >
                <ConversionFields :items="conversionItems" :values="konversi" />
            </SectionCard>

            <SectionCard :title="isGasIn ? 'Upload Foto Gas In' : 'Upload Foto'" icon="camera">
                <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <div v-for="slot in photoSlots" :key="slot.field">
                        <PhotoUploadField
                            v-model="files[slot.field]"
                            :label="slot.label"
                            :field="slot.field"
                            :accept="slot.accept"
                            :disabled="!hasCustomer"
                            :camera-only="isCameraOnlySlot(slot)"
                            :clearable="canRemove"
                        />
                        <div v-if="uploadStatus[slot.field] || files[slot.field]" class="mt-2 rounded-sm bg-blue-100 p-2 text-xs">
                            {{ uploadStatus[slot.field] || 'File siap untuk diupload' }}
                        </div>
                    </div>
                </div>
            </SectionCard>


            <div class="flex justify-end gap-3">
                <v-btn variant="tonal" :href="backUrl" @click.prevent="router.visit(backUrl)">Batal</v-btn>
                <v-btn type="submit" color="primary" variant="flat" :prepend-icon="mdiContentSave" :loading="submitting" :disabled="!canSubmit">Simpan</v-btn>
            </div>
        </form>
    </div>
</template>
