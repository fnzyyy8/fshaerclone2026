<script setup lang="ts">
import { mdiContentSave, mdiEye, mdiLock } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import IsometricEditor from '@/domains/modules/components/IsometricEditor.vue';
import IsometricSourcePicker from '@/domains/modules/components/IsometricSourcePicker.vue';
import ConversionFields from '@/domains/modules/components/ConversionFields.vue';
import GasInMeterFields from '@/domains/modules/components/GasInMeterFields.vue';
import MaterialFields from '@/domains/modules/components/MaterialFields.vue';
import PneumaticFields from '@/domains/modules/components/PneumaticFields.vue';
import PhotoReuploadSlot from '@/domains/modules/components/PhotoReuploadSlot.vue';
import { updateRecord } from '@/domains/modules/services/moduleFormApi';
import type { ConversionItem, EditLock, EditPhotoSlot, EditRecord, FormModule, GasInMeterValues, IsometricSettings, IsometricSource, IsometricSourceOption, MaterialField, PneumaticValues, UserOption } from '@/domains/modules/types/form';
import { applyBom, conversionPayload, conversionValues, errorLines, isMaterialComplete, ISOMETRIC_SLOT, listBackUrl, materialValues, slotForSource } from '@/domains/modules/utils/module-form';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import StatusBadge from '@/shared/components/ui/StatusBadge.vue';
import { useToast } from '@/shared/composables/useToast';
import { formatDate } from '@/shared/utils/format';

// Edit page of an input module: /sk/{id}/edit, /sr/{id}/edit, /gas-in/{id}/edit (was
// sk|sr|gas-in/edit.blade.php). SK / SR: isometric drawing and materials, locked once
// the customer signed. Gas In: date and notes. Every module: re-upload photos as drafts.

const props = defineProps<{
    module: FormModule;
    materials: MaterialField[];
    photo_slots: EditPhotoSlot[];
    record: EditRecord;
    /** Accounts of the customer's project; null unless the user is a super admin. */
    officers: UserOption[] | null;
    material_lock: EditLock;
    /** SK only: conversion appliances of the customer's project with the saved counts. */
    conversion_items: ConversionItem[];
    isometric: IsometricSettings | null;
    isometric_sources: IsometricSourceOption[];
    tapping_options: string[];
}>();

const toast = useToast();
const label = props.module.label;
const isSr = props.module.key === 'sr';
const isGasIn = props.module.key === 'gas_in';
const recordUrl = `${props.module.index_url}/${props.record.id}`;
const backUrl = listBackUrl(props.module.key, props.module.index_url);
const locked = props.material_lock.locked;

setLayoutProps({ title: `Edit ${label}` });

const initial = props.record.values;
const text = (field: string): string => String(initial[field] ?? '');

const createdBy = ref<number | null>(props.record.created_by);
const date = ref(props.record.date);
const values = reactive(materialValues(props.materials, initial));
const konversi = reactive(conversionValues(props.conversion_items));
const extra = reactive({ jenis_tapping: text('jenis_tapping'), no_seri_mgrt: text('no_seri_mgrt'), merk_brand_mgrt: text('merk_brand_mgrt'), nama_operator: text('nama_operator'), notes: text('notes') });
const meter = ref<GasInMeterValues>({ awal_kalibrasi: text('awal_kalibrasi'), stand_meter_awal: text('stand_meter_awal'), tekanan: text('tekanan'), suhu: text('suhu') });
const pneumatic = ref<PneumaticValues>({ tekanan_uji: text('tekanan_uji'), holding_time: text('holding_time') });
const pneumaticComplete = computed(() => isGasIn || (pneumatic.value.tekanan_uji !== '' && pneumatic.value.holding_time !== ''));
const updating = ref(false);
// Null for records saved before the choice existed (and from the mobile app).
const savedSource = computed(() => (props.record.values.isometric_source as IsometricSource | null) ?? null);
const isoSource = ref<IsometricSource | null>(savedSource.value);
// The upload rules follow the saved source: the server checks uploads against it.
const slots = computed(() => props.photo_slots.map((slot) => slotForSource(slot, savedSource.value)));
// The isometric file is uploaded in the Sumber Isometrik card, only for the saved upload
// source (gambar / scan, or none on old records) and while the choice is unchanged.
const isoSlot = computed(() =>
    savedSource.value !== 'aplikasi' && isoSource.value === savedSource.value ? slots.value.find((s) => s.field === ISOMETRIC_SLOT) : undefined,
);
const photoSlots = computed(() => slots.value.filter((s) => s.field !== ISOMETRIC_SLOT));

const statusLabel = props.record.status.replace(/_/g, ' ').toUpperCase();
const officerOptions = computed(() => (props.officers ?? []).map((u) => ({ value: u.id, title: u.name })));
const materialComplete = computed(() => isMaterialComplete(props.materials, values));
// SR needs the operator's name (required on web).
const canUpdate = computed(
    () => !updating.value && !locked && !!date.value && materialComplete.value && pneumaticComplete.value && (!isSr || !!extra.nama_operator.trim()),
);

function onBom(totals: Record<string, number>): void {
    if (!locked) applyBom(props.materials, values, totals);
}

function payload(): Record<string, unknown> {
    // Empty optional fields are sent as '' so a cleared value is saved as empty.
    const data: Record<string, unknown> = { [props.module.date_field]: date.value, ...values };
    if (isSr) {
        Object.assign(data, { jenis_tapping: extra.jenis_tapping ?? '', no_seri_mgrt: extra.no_seri_mgrt, merk_brand_mgrt: extra.merk_brand_mgrt, nama_operator: extra.nama_operator });
    }
    if (isGasIn) Object.assign(data, { notes: extra.notes }, meter.value);
    else Object.assign(data, pneumatic.value);
    if (isoSource.value) data.isometric_source = isoSource.value;
    if (props.officers && createdBy.value) data.created_by = createdBy.value;
    if (props.conversion_items.length) data.konversi = conversionPayload(props.conversion_items, konversi);
    return data;
}

async function update(): Promise<void> {
    if (!canUpdate.value) return;
    updating.value = true;
    const result = await updateRecord(recordUrl, payload());
    updating.value = false;

    const what = isGasIn ? 'Informasi Gas In' : 'Material';
    if (result.success) {
        toast.success(`${what} berhasil diupdate!`);
        // A new isometric source changes the photo slot rules: reload them from the server.
        if (isoSource.value !== savedSource.value) router.reload({ only: ['record', 'photo_slots'] });
    } else {
        toast.error([result.message || `Gagal update ${isGasIn ? 'informasi' : 'material'}`, ...errorLines(result.errors)].join(' '));
    }
}
</script>

<template>
    <Head :title="`Edit ${label} ${record.reff_id_pelanggan}`" />

    <div class="space-y-6">
        <PageHeader :title="`Edit ${label}`" :subtitle="`Reff ID: ${record.reff_id_pelanggan}`" :back-url="backUrl">
            <template #actions>
                <v-btn :href="recordUrl" variant="tonal" :prepend-icon="mdiEye" @click.prevent="router.visit(recordUrl)">Detail</v-btn>
            </template>
        </PageHeader>

        <SectionCard inset="p-4 sm:p-5">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <!-- Only a super admin may change the officer, to an account of the customer's project. -->
                <v-autocomplete
                    v-if="officers"
                    v-model="createdBy"
                    :items="officerOptions"
                    :label="`Nama Petugas ${label}`"
                    :placeholder="record.created_by_name ?? 'Pilih petugas'"
                    persistent-placeholder
                    :disabled="locked"
                    no-data-text="Belum ada akun yang terhubung ke proyek ini"
                    hide-details
                />
                <div v-else>
                    <div class="mb-1 text-xs font-semibold tracking-wide text-gray-500 uppercase">Nama Petugas {{ label }}</div>
                    <div class="text-sm font-semibold text-gray-800">{{ record.created_by_name ?? '-' }}</div>
                </div>
                <div>
                    <div class="mb-1 text-xs font-semibold tracking-wide text-gray-500 uppercase">{{ module.date_label }}</div>
                    <div class="text-sm font-semibold text-gray-800">{{ record.date ? formatDate(record.date) : '-' }}</div>
                </div>
                <div class="sm:col-span-2 lg:col-span-1">
                    <div class="mb-1 text-xs font-semibold tracking-wide text-gray-500 uppercase">Status</div>
                    <StatusBadge :status="record.status" :label="statusLabel" />
                </div>
            </div>
        </SectionCard>

        <IsometricSourcePicker
            v-if="isometric_sources.length"
            v-model="isoSource"
            :options="isometric_sources"
            :disabled="locked"
            hint="Perubahan sumber disimpan saat klik Update Material."
        >
            <div v-if="isoSlot" class="mt-4 max-w-xl">
                <PhotoReuploadSlot :photo-slot="isoSlot" :record-url="recordUrl" />
            </div>
            <p v-else-if="isoSource !== savedSource && isoSource !== 'aplikasi'" class="mt-3 text-xs text-amber-700">
                Klik Update Material dulu untuk menyimpan sumber ini, lalu upload file isometriknya di sini.
            </p>
        </IsometricSourcePicker>

        <IsometricEditor v-if="isometric && !isGasIn && (isoSource === 'aplikasi' || isoSource === null)" :module="isSr ? 'sr' : 'sk'" :reff-id="record.reff_id_pelanggan" :settings="isometric" @materials="onBom" />

        <form v-if="!isGasIn" @submit.prevent="update">
            <SectionCard :title="`Edit Material ${label}`" icon="clipboard-list">
                <template #actions>
                    <v-chip v-if="locked" color="error" variant="tonal" size="small" :prepend-icon="mdiLock">Terkunci (Sudah TTD)</v-chip>
                    <v-chip v-else-if="isoSource === 'aplikasi' || isoSource === null" color="orange" variant="tonal" size="small">Otomatis dari Isometrik (Dapat Diedit)</v-chip>
                </template>

                <v-alert v-if="locked" type="error" variant="tonal" density="compact" class="mb-4 text-sm" :title="`Update Material ${label} Terkunci`">
                    {{ material_lock.message }}
                </v-alert>

                <div class="space-y-5">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <DatePickerField v-model="date" :label="`${module.date_label} *`" :max="module.max_date" :disabled="locked" />
                        <v-select v-if="isSr" v-model="extra.jenis_tapping" :items="tapping_options" label="Jenis Tapping" placeholder="Pilih Jenis Tapping" clearable :disabled="locked" />
                        <v-text-field v-if="isSr" v-model="extra.nama_operator" label="Nama Operator *" placeholder="Nama operator yang memasang SR" maxlength="100" :disabled="locked" />
                        <PneumaticFields v-model="pneumatic" :disabled="locked" />
                    </div>

                    <div v-if="isSr" class="rounded-lg border border-blue-200 bg-blue-50 p-4">
                        <h3 class="mb-3 text-sm font-medium text-blue-800"><i class="fas fa-gas-pump mr-2"></i>Informasi Meter Gas Rumah Tangga (MGRT)</h3>
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <v-text-field v-model="extra.no_seri_mgrt" label="No Seri MGRT" placeholder="Masukkan nomor seri MGRT" maxlength="50" :disabled="locked" bg-color="white" />
                            <v-text-field v-model="extra.merk_brand_mgrt" label="Merk/Brand MGRT" placeholder="Masukkan merk/brand MGRT" maxlength="50" :disabled="locked" bg-color="white" />
                        </div>
                    </div>

                    <MaterialFields :materials="materials" :values="values" :disabled="locked" />

                    <div v-if="conversion_items.length" class="rounded-lg border border-orange-200 bg-orange-50 p-4">
                        <h3 class="mb-3 text-sm font-medium text-orange-800"><i class="fas fa-fire mr-2"></i>Alat Konversi</h3>
                        <ConversionFields :items="conversion_items" :values="konversi" :disabled="locked" />
                    </div>
                </div>

                <div class="mt-4 flex justify-end">
                    <v-btn type="submit" color="success" variant="flat" :prepend-icon="locked ? mdiLock : mdiContentSave" :loading="updating" :disabled="!canUpdate">
                        {{ locked ? 'Terkunci (Sudah TTD)' : 'Update Material' }}
                    </v-btn>
                </div>

            </SectionCard>
        </form>

        <form v-else @submit.prevent="update">
            <SectionCard title="Edit Informasi Gas In" icon="gas-pump">
                <div class="grid grid-cols-1 gap-x-4 gap-y-5 md:grid-cols-2">
                    <DatePickerField v-model="date" :label="`${module.date_label} *`" :max="module.max_date" />
                    <GasInMeterFields v-model="meter" />
                    <v-textarea v-model="extra.notes" label="Catatan" rows="3" auto-grow placeholder="Catatan Gas In atau keterangan (opsional)" class="md:col-span-2" />
                </div>
                <div class="mt-4 flex justify-end">
                    <v-btn type="submit" color="success" variant="flat" :prepend-icon="mdiContentSave" :loading="updating" :disabled="!canUpdate">Update Info</v-btn>
                </div>
                <v-alert type="warning" variant="tonal" density="compact" class="mt-4 text-sm" title="Catatan:">
                    <ul class="space-y-1">
                        <li>• Hanya bisa edit saat status DRAFT</li>
                        <li>• Tanggal Gas In wajib diisi</li>
                    </ul>
                </v-alert>
            </SectionCard>
        </form>

        <SectionCard title="Upload / Re-upload Foto" icon="camera">
            <div class="grid grid-cols-1 gap-6" :class="isGasIn ? 'md:grid-cols-2' : 'md:grid-cols-2 lg:grid-cols-3'">
                <PhotoReuploadSlot v-for="slot in photoSlots" :key="slot.field" :photo-slot="slot" :record-url="recordUrl" />
            </div>
        </SectionCard>
    </div>
</template>
