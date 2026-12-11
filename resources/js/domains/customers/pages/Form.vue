<script setup lang="ts">
import { mdiCheckCircle, mdiContentSave, mdiCrosshairsGps, mdiOpenInNew, mdiRestore } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import LocationOptionFields from '@/domains/customers/components/LocationOptionFields.vue';
import RegionTreeFields from '@/domains/customers/components/RegionTreeFields.vue';
import { displayReffId, useCustomerForm } from '@/domains/customers/composables/useCustomerForm';
import type { CustomerEditData, FormProject, LocationOptions, ProjectRegionHierarchy } from '@/domains/customers/types/customer';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import { useConfirm } from '@/shared/composables/useConfirm';

const props = defineProps<{
    customer: CustomerEditData | null;
    projects: FormProject[];
    projectRegions: Record<string, ProjectRegionHierarchy>;
    defaultProjectId: string;
    projectLocked: boolean;
    canManageStatus: boolean;
    locationOptions?: LocationOptions;
}>();

const state = useCustomerForm(props.customer, props.defaultProjectId, props.projectRegions);
const { form, editing, reffState, checkReffId, locating, useCurrentLocation, canSubmit } = state;
// Fields two per row inside each card. Flex-wrap instead of a grid so a field left
// alone on its row (e.g. RW when Padukuhan is hidden) grows to the full width;
// `row-full` gives a field a row of its own. `items-start` keeps each field its own
// height, so a field with a hint below it does not stretch its neighbour.
// Important (!) because Vuetify's own `flex` on .v-input would otherwise win.
const fieldRows =
    'flex flex-wrap items-start gap-x-5 gap-y-6 [&>*]:grow! [&>*]:basis-full! md:[&>*]:basis-[calc(50%-0.625rem)]! [&>.row-full]:basis-full!';

const { confirm } = useConfirm();

setLayoutProps({ title: editing ? 'Edit Calon Pelanggan' : 'Tambah Calon Pelanggan' });

const regionFields = ref<InstanceType<typeof RegionTreeFields> | null>(null);
const locationFields = ref<InstanceType<typeof LocationOptionFields> | null>(null);

const projectOptions = computed(() => props.projects.map((p) => ({ value: String(p.id), label: `${p.nama_proyek} (${p.kode_proyek})` })));
const lockedProject = computed(() => (props.projectLocked ? props.projects.find((p) => String(p.id) === form.project_id) : undefined));
const backUrl = editing ? `/customers/${props.customer!.reff_id_pelanggan}` : '/customers';
const statusChanged = computed(() => editing && (form.status !== props.customer!.status || form.progress_status !== props.customer!.progress_status));

const jenisOptions = [
    { value: 'pengembangan', label: 'Pengembangan' },
    { value: 'penetrasi', label: 'Penetrasi' },
    { value: 'on_the_spot_penetrasi', label: 'On The Spot Penetrasi' },
    { value: 'on_the_spot_pengembangan', label: 'On The Spot Pengembangan' },
];
const sourceOptions = [
    { value: 'manual', label: 'Manual Input' },
    { value: 'gps', label: 'GPS' },
    { value: 'maps', label: 'Google Maps' },
    { value: 'survey', label: 'Survey' },
];
const statusOptions = ['pending', 'lanjut', 'in_progress', 'batal'].map((v) => ({ value: v, label: v === 'in_progress' ? 'In Progress' : v.charAt(0).toUpperCase() + v.slice(1) }));
const progressOptions = [
    { value: 'validasi', label: 'Validasi' },
    { value: 'sk', label: 'SK' },
    { value: 'sr', label: 'SR' },
    { value: 'gas_in', label: 'Gas In' },
    { value: 'done', label: 'Done' },
    { value: 'batal', label: 'Batal' },
];

function pickProject(value: string | null): void {
    form.project_id = value ?? '';
    regionFields.value?.cascadeFrom('project');
}

// Under Reference ID while creating: how it will be shown, then the format tip.
const reffMessages = computed(() => {
    if (editing) return [];
    const shown = form.reff_id_pelanggan ? displayReffId(form.reff_id_pelanggan) : '';
    return [
        ...(shown && shown !== form.reff_id_pelanggan ? [`Akan ditampilkan sebagai: ${shown}`] : []),
        'Tip: 6 angka (123456) akan ditampilkan sebagai "00123456" di sistem',
    ];
});

function submit(): void {
    locationFields.value?.commitPending();
    state.submit();
}

async function reset(): Promise<void> {
    if (!editing && !(await confirm({ text: 'Apakah Anda yakin ingin mengosongkan form?' }))) return;
    state.reset();
}

async function cancel(): Promise<void> {
    if (form.isDirty && !(await confirm({ text: 'Ada perubahan yang belum disimpan. Yakin ingin membatalkan?' }))) return;
    router.visit(backUrl);
}
</script>

<template>
    <Head :title="editing ? 'Edit Calon Pelanggan' : 'Tambah Calon Pelanggan'" />

    <div class="space-y-6">
        <PageHeader :title="editing ? 'Edit Calon Pelanggan' : 'Tambah Calon Pelanggan Baru'" :back-url="backUrl">
            <template #subtitle>
                <template v-if="editing">
                    {{ customer!.nama_pelanggan }} • {{ customer!.reff_id_pelanggan }} • Status: {{ customer!.status }} | Progress: {{ customer!.progress_status }}
                </template>
                <template v-else>Daftarkan calon pelanggan gas JARS</template>
            </template>
        </PageHeader>

        <form class="space-y-6" @submit.prevent="submit">
            <SectionCard inset="p-3" title="Informasi Dasar" icon="user" description="Data identitas calon pelanggan">
                <div :class="fieldRows">
                    <v-text-field
                        v-if="lockedProject"
                        label="Proyek"
                        :model-value="lockedProject.nama_proyek"
                        readonly
                        class="row-full"
                    >
                        <template #append-inner>
                            <v-chip size="small" color="secondary" variant="tonal" label>{{ lockedProject.kode_proyek }}</v-chip>
                        </template>
                    </v-text-field>
                    <v-select
                        v-else
                        :model-value="form.project_id || null"
                        :items="projectOptions"
                        item-title="label"
                        item-value="value"
                        :label="editing ? 'Proyek' : 'Proyek *'"
                        :placeholder="editing ? '-- Belum Ada Proyek --' : '-- Pilih Proyek --'"
                        :error-messages="form.errors.project_id"
                        :hint="editing ? undefined : 'Pilihan Provinsi, Kota/Kab, Kecamatan, Kelurahan, dan Padukuhan/Desa dibatasi sesuai cakupan wilayah proyek yang dipilih.'"
                        persistent-hint
                        clearable
                        class="row-full"
                        @update:model-value="pickProject"
                    />

                    <v-text-field
                        v-model="form.reff_id_pelanggan"
                        :label="editing ? 'Reference ID' : 'Reference ID *'"
                        placeholder="123456, REF001, AGS001, etc..."
                        :readonly="editing"
                        :loading="reffState === 'checking'"
                        :error-messages="form.errors.reff_id_pelanggan || (reffState === 'taken' ? 'Reference ID sudah digunakan' : undefined)"
                        :messages="reffMessages"
                        @input="checkReffId"
                    >
                        <template v-if="reffState === 'available'" #append-inner>
                            <v-icon :icon="mdiCheckCircle" color="success" title="Reference ID tersedia" />
                        </template>
                    </v-text-field>

                    <v-text-field
                        v-model="form.nama_pelanggan"
                        label="Nama Calon Pelanggan *"
                        placeholder="Nama lengkap calon pelanggan"
                        :error-messages="form.errors.nama_pelanggan"
                    />
                    <v-text-field
                        v-model="form.no_telepon"
                        label="Nomor Telepon *"
                        type="tel"
                        placeholder="08123456789"
                        :error-messages="form.errors.no_telepon"
                    />
                    <v-text-field
                        v-if="editing"
                        v-model="form.no_ktp"
                        label="No. KTP / NIK"
                        placeholder="16 digit NIK"
                        maxlength="20"
                        :error-messages="form.errors.no_ktp"
                    />
                    <v-text-field v-model="form.email" label="Email" type="email" placeholder="email@example.com" :error-messages="form.errors.email" />

                    <LocationOptionFields v-if="editing && locationOptions" ref="locationFields" :state="state" :options="locationOptions" />
                    <RegionTreeFields v-else ref="regionFields" :state="state" />

                    <v-text-field v-model="form.rt" label="RT" placeholder="01" maxlength="10" :error-messages="form.errors.rt" />
                    <v-text-field v-model="form.rw" label="RW" placeholder="02" maxlength="10" :error-messages="form.errors.rw" />
                    <v-select v-model="form.jenis_pelanggan" :items="jenisOptions" item-title="label" item-value="value" label="Jenis Calon Pelanggan" />
                    <v-textarea
                        v-model="form.alamat"
                        label="Alamat Lengkap *"
                        placeholder="Alamat lengkap termasuk kode pos"
                        rows="3"
                        auto-grow
                        :error-messages="form.errors.alamat"
                        class="row-full"
                    />
                    <v-textarea
                        v-model="form.keterangan"
                        label="Keterangan"
                        placeholder="Catatan tambahan (opsional)"
                        rows="3"
                        auto-grow
                        :error-messages="form.errors.keterangan"
                        class="row-full"
                    />
                </div>
            </SectionCard>

            <SectionCard inset="p-3" title="Informasi Lokasi" icon="map-marker-alt" description="Koordinat GPS lokasi pelanggan (opsional)">
                <div :class="fieldRows">
                    <v-text-field v-model="form.latitude" label="Latitude" type="number" step="any" placeholder="-7.8014" :error-messages="form.errors.latitude" />
                    <v-text-field v-model="form.longitude" label="Longitude" type="number" step="any" placeholder="110.3695" :error-messages="form.errors.longitude" />
                    <v-select v-model="form.coordinate_source" :items="sourceOptions" item-title="label" item-value="value" label="Sumber Koordinat" />
                    <div class="flex items-end">
                        <v-btn
                            block
                            color="secondary"
                            variant="flat"
                            height="40"
                            :prepend-icon="mdiCrosshairsGps"
                            :loading="locating"
                            @click="useCurrentLocation"
                        >
                            Ambil Lokasi Saat Ini
                        </v-btn>
                    </div>
                    <v-alert v-if="form.latitude && form.longitude" type="success" variant="tonal" density="compact" title="Koordinat Valid" class="row-full text-sm">
                        Lokasi: {{ form.latitude }}, {{ form.longitude }}
                        <div>
                            <v-btn
                                :href="`https://www.google.com/maps?q=${form.latitude},${form.longitude}`"
                                target="_blank"
                                rel="noopener"
                                variant="text"
                                size="small"
                                color="secondary"
                                :append-icon="mdiOpenInNew"
                                class="mt-1 px-0"
                            >
                                Lihat di Google Maps
                            </v-btn>
                        </div>
                    </v-alert>
                </div>
            </SectionCard>

            <SectionCard v-if="editing && canManageStatus" inset="p-3" title="Manajemen Status" icon="tasks" description="Update status dan progress calon pelanggan">
                <div :class="fieldRows">
                    <v-select v-model="form.status" :items="statusOptions" item-title="label" item-value="value" label="Status Calon Pelanggan" :error-messages="form.errors.status" />
                    <v-select
                        v-model="form.progress_status"
                        :items="progressOptions"
                        item-title="label"
                        item-value="value"
                        label="Progress Status"
                        :error-messages="form.errors.progress_status"
                    />
                </div>
                <v-alert v-if="statusChanged" type="warning" variant="tonal" density="compact" class="mt-4 text-sm">
                    Perubahan status atau progress dapat mempengaruhi workflow calon pelanggan. Pastikan perubahan sudah sesuai
                    dengan kondisi aktual.
                </v-alert>
            </SectionCard>

            <SectionCard v-if="editing" inset="p-3" title="Riwayat Perubahan" icon="history" description="Catatan perubahan terakhir">
                <div class="space-y-1 text-sm text-gray-700">
                    <p><strong>Dibuat:</strong> {{ customer!.created_at ?? '-' }}</p>
                    <p><strong>Diperbarui:</strong> {{ customer!.updated_at ?? '-' }}</p>
                    <p><strong>Registrasi:</strong> {{ customer!.tanggal_registrasi ?? '-' }}</p>
                </div>
            </SectionCard>

            <SectionCard v-else inset="p-3" title="Ringkasan Registrasi">
                <dl class="grid grid-cols-1 gap-4 text-sm md:grid-cols-3">
                    <div><dt class="text-gray-500">Reference ID:</dt><dd class="font-medium text-gray-900">{{ form.reff_id_pelanggan ? displayReffId(form.reff_id_pelanggan) : 'Belum diisi' }}</dd></div>
                    <div><dt class="text-gray-500">Status Awal:</dt><dd class="font-medium text-yellow-700">Pending Validation</dd></div>
                    <div><dt class="text-gray-500">Tanggal Registrasi:</dt><dd class="font-medium text-gray-900">{{ new Date().toLocaleDateString('id-ID') }}</dd></div>
                </dl>
                <v-alert type="info" variant="tonal" density="compact" title="Langkah Selanjutnya" class="mt-4 text-sm">
                    <ul class="mt-1 list-inside list-disc">
                        <li>Pelanggan akan masuk status "Pending Validation"</li>
                        <li>Tracer akan memvalidasi data pelanggan</li>
                        <li>Setelah divalidasi, dapat memulai proses SK</li>
                    </ul>
                </v-alert>
            </SectionCard>
            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex gap-3">
                    <v-btn variant="outlined" color="neutral" height="40" :prepend-icon="mdiRestore" @click="reset">
                        {{ editing ? 'Reset Changes' : 'Reset Form' }}
                    </v-btn>
                    <v-btn v-if="editing" variant="tonal" color="neutral" height="40" @click="cancel">Cancel</v-btn>
                    <v-btn v-else variant="tonal" color="neutral" height="40" @click="router.visit('/customers')">Kembali</v-btn>
                </div>
                <v-btn
                    type="submit"
                    color="primary"
                    variant="flat"
                    height="40"
                    :prepend-icon="mdiContentSave"
                    :disabled="!canSubmit"
                    :loading="form.processing"
                   
                >
                    {{ editing ? 'Update Calon Pelanggan' : 'Daftarkan Calon Pelanggan' }}
                </v-btn>
            </div>
        </form>
    </div>
</template>
