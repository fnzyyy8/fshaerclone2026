<script setup lang="ts">
import { mdiContentSave, mdiEye, mdiLock } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import IsometricEditor from '@/domains/modules/components/IsometricEditor.vue';
import MaterialFields from '@/domains/modules/components/MaterialFields.vue';
import PhotoReuploadSlot from '@/domains/modules/components/PhotoReuploadSlot.vue';
import { updateRecord } from '@/domains/modules/services/moduleFormApi';
import type { EditLock, EditPhotoSlot, EditRecord, FormModule, IsometricSettings, MaterialField, UserOption } from '@/domains/modules/types/form';
import { applyBom, errorLines, isMaterialComplete, listBackUrl, materialValues } from '@/domains/modules/utils/module-form';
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
    users: UserOption[];
    material_lock: EditLock;
    isometric: IsometricSettings | null;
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
const extra = reactive({ jenis_tapping: text('jenis_tapping'), no_seri_mgrt: text('no_seri_mgrt'), merk_brand_mgrt: text('merk_brand_mgrt'), nama_operator: text('nama_operator'), notes: text('notes') });
const updating = ref(false);

const statusLabel = props.record.status.replace(/_/g, ' ').toUpperCase();
const userOptions = computed(() => props.users.map((u) => ({ value: u.id, title: u.name })));
const materialComplete = computed(() => isMaterialComplete(props.materials, values));
// SR needs the operator's name (required on web).
const canUpdate = computed(
    () => !updating.value && !locked && !!date.value && materialComplete.value && (!isSr || !!extra.nama_operator.trim()),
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
    if (isGasIn) data.notes = extra.notes;
    if (createdBy.value) data.created_by = createdBy.value;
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
                <v-autocomplete
                    v-model="createdBy"
                    :items="userOptions"
                    label="Created By"
                    placeholder="Pilih User"
                    :disabled="locked"
                    hide-details
                />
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

        <IsometricEditor v-if="isometric && !isGasIn" :module="isSr ? 'sr' : 'sk'" :reff-id="record.reff_id_pelanggan" :settings="isometric" @materials="onBom" />

        <form v-if="!isGasIn" @submit.prevent="update">
            <SectionCard :title="`Edit Material ${label}`" icon="clipboard-list">
                <template #actions>
                    <v-chip v-if="locked" color="error" variant="tonal" size="small" :prepend-icon="mdiLock">Terkunci (Sudah TTD)</v-chip>
                    <v-chip v-else color="orange" variant="tonal" size="small">Otomatis dari Isometrik (Dapat Diedit)</v-chip>
                </template>

                <v-alert v-if="locked" type="error" variant="tonal" density="compact" class="mb-4 text-sm" :title="`Update Material ${label} Terkunci`">
                    {{ material_lock.message }}
                </v-alert>

                <div class="space-y-5">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <DatePickerField v-model="date" :label="`${module.date_label} *`" :disabled="locked" />
                        <v-select v-if="isSr" v-model="extra.jenis_tapping" :items="tapping_options" label="Jenis Tapping" placeholder="Pilih Jenis Tapping" clearable :disabled="locked" />
                        <v-text-field v-if="isSr" v-model="extra.nama_operator" label="Nama Operator *" placeholder="Nama operator yang memasang SR" maxlength="100" :disabled="locked" />
                    </div>

                    <div v-if="isSr" class="rounded-lg border border-blue-200 bg-blue-50 p-4">
                        <h3 class="mb-3 text-sm font-medium text-blue-800"><i class="fas fa-gas-pump mr-2"></i>Informasi Meter Gas Rumah Tangga (MGRT)</h3>
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <v-text-field v-model="extra.no_seri_mgrt" label="No Seri MGRT" placeholder="Masukkan nomor seri MGRT" maxlength="50" :disabled="locked" bg-color="white" />
                            <v-text-field v-model="extra.merk_brand_mgrt" label="Merk/Brand MGRT" placeholder="Masukkan merk/brand MGRT" maxlength="50" :disabled="locked" bg-color="white" />
                        </div>
                    </div>

                    <MaterialFields :materials="materials" :values="values" :disabled="locked" />
                </div>

                <div class="mt-4 flex justify-end">
                    <v-btn type="submit" color="success" variant="flat" :prepend-icon="locked ? mdiLock : mdiContentSave" :loading="updating" :disabled="!canUpdate">
                        {{ locked ? 'Terkunci (Sudah TTD)' : 'Update Material' }}
                    </v-btn>
                </div>

                <v-alert type="warning" variant="tonal" density="compact" class="mt-4 text-sm" title="Catatan Material:">
                    <ul class="space-y-1">
                        <li>• Semua field bertanda (*) wajib diisi</li>
                        <li v-if="!isSr">• Field Tee 1/2" bersifat opsional</li>
                        <li>• Material harus sesuai dengan gambar isometrik {{ label }}</li>
                        <li>• Hanya bisa edit saat status DRAFT</li>
                    </ul>
                </v-alert>
            </SectionCard>
        </form>

        <form v-else @submit.prevent="update">
            <SectionCard title="Edit Informasi Gas In" icon="gas-pump">
                <div class="grid grid-cols-1 gap-x-4 gap-y-5 md:grid-cols-2">
                    <DatePickerField v-model="date" :label="`${module.date_label} *`" />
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
                <PhotoReuploadSlot v-for="slot in photo_slots" :key="slot.field" :photo-slot="slot" :record-url="recordUrl" />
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
    </div>
</template>
