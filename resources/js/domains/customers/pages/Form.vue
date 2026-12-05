<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import LocationOptionFields from '@/domains/customers/components/LocationOptionFields.vue';
import RegionTreeFields from '@/domains/customers/components/RegionTreeFields.vue';
import { displayReffId, useCustomerForm } from '@/domains/customers/composables/useCustomerForm';
import type { CustomerEditData, FormProject, LocationOptions, ProjectRegionHierarchy } from '@/domains/customers/types/customer';
import FormField from '@/shared/components/form/FormField.vue';
import SelectInput from '@/shared/components/form/SelectInput.vue';
import TextareaInput from '@/shared/components/form/TextareaInput.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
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

function onProjectChange(): void {
    regionFields.value?.cascadeFrom('project');
}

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
            <SectionCard title="Informasi Dasar" icon="user" description="Data identitas calon pelanggan">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <FormField label="Proyek" :required="!editing" :error="form.errors.project_id" class="md:col-span-2">
                        <div v-if="lockedProject" class="flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3.5 py-2 text-sm">
                            <span class="font-medium text-gray-900">{{ lockedProject.nama_proyek }}</span>
                            <span class="rounded-sm bg-aergas-navy/10 px-2 py-0.5 text-xs text-aergas-navy">{{ lockedProject.kode_proyek }}</span>
                        </div>
                        <SelectInput
                            v-else
                            v-model="form.project_id"
                            :options="projectOptions"
                            :placeholder="editing ? '-- Belum Ada Proyek --' : '-- Pilih Proyek --'"
                            :invalid="!!form.errors.project_id"
                            :required="!editing"
                            @change="onProjectChange"
                        />
                        <p v-if="!editing" class="mt-1 text-xs text-gray-500">
                            Pilihan Provinsi, Kota/Kab, Kecamatan, Kelurahan, dan Padukuhan/Desa dibatasi sesuai cakupan wilayah proyek yang dipilih.
                        </p>
                    </FormField>

                    <FormField label="Reference ID" :required="!editing" :error="form.errors.reff_id_pelanggan || (reffState === 'taken' ? 'Reference ID sudah digunakan' : undefined)">
                        <TextInput
                            v-model="form.reff_id_pelanggan"
                            :readonly="editing"
                            :class="{ 'bg-gray-100': editing }"
                            placeholder="123456, REF001, AGS001, etc..."
                            :invalid="!!form.errors.reff_id_pelanggan || reffState === 'taken'"
                            :required="!editing"
                            @input="checkReffId"
                        />
                        <template v-if="!editing">
                            <p v-if="reffState === 'checking'" class="mt-1 text-xs text-gray-500"><i class="fas fa-spinner fa-spin mr-1"></i>Memeriksa...</p>
                            <p v-else-if="reffState === 'available'" class="mt-1 text-xs text-green-600"><i class="fas fa-check-circle mr-1"></i>Reference ID tersedia</p>
                            <p v-if="form.reff_id_pelanggan && displayReffId(form.reff_id_pelanggan) !== form.reff_id_pelanggan" class="mt-1 text-xs text-blue-600">
                                <i class="fas fa-info-circle mr-1"></i>Akan ditampilkan sebagai: <strong>{{ displayReffId(form.reff_id_pelanggan) }}</strong>
                            </p>
                            <p class="mt-1 text-xs text-gray-500">💡 Tip: 6 angka (123456) akan ditampilkan sebagai "00123456" di sistem</p>
                        </template>
                    </FormField>

                    <FormField label="Nama Calon Pelanggan" required :error="form.errors.nama_pelanggan">
                        <TextInput v-model="form.nama_pelanggan" placeholder="Nama lengkap calon pelanggan" :invalid="!!form.errors.nama_pelanggan" required />
                    </FormField>
                    <FormField label="Nomor Telepon" required :error="form.errors.no_telepon">
                        <TextInput v-model="form.no_telepon" type="tel" placeholder="08123456789" :invalid="!!form.errors.no_telepon" required />
                    </FormField>
                    <FormField v-if="editing" label="No. KTP / NIK" :error="form.errors.no_ktp">
                        <TextInput v-model="form.no_ktp" placeholder="16 digit NIK" maxlength="20" :invalid="!!form.errors.no_ktp" />
                    </FormField>
                    <FormField label="Email" :error="form.errors.email">
                        <TextInput v-model="form.email" type="email" placeholder="email@example.com" :invalid="!!form.errors.email" />
                    </FormField>

                    <LocationOptionFields v-if="editing && locationOptions" ref="locationFields" :state="state" :options="locationOptions" />
                    <RegionTreeFields v-else ref="regionFields" :state="state" />

                    <FormField label="RT" :error="form.errors.rt">
                        <TextInput v-model="form.rt" placeholder="01" maxlength="10" :invalid="!!form.errors.rt" />
                    </FormField>
                    <FormField label="RW" :error="form.errors.rw">
                        <TextInput v-model="form.rw" placeholder="02" maxlength="10" :invalid="!!form.errors.rw" />
                    </FormField>
                    <FormField label="Jenis Calon Pelanggan">
                        <SelectInput v-model="form.jenis_pelanggan" :options="jenisOptions" />
                    </FormField>
                    <FormField label="Alamat Lengkap" required :error="form.errors.alamat" class="md:col-span-2">
                        <TextareaInput v-model="form.alamat" rows="3" placeholder="Alamat lengkap termasuk kode pos" :invalid="!!form.errors.alamat" required />
                    </FormField>
                    <FormField label="Keterangan" :error="form.errors.keterangan" class="md:col-span-2">
                        <TextareaInput v-model="form.keterangan" rows="2" placeholder="Catatan tambahan (opsional)" />
                    </FormField>
                </div>
            </SectionCard>

            <SectionCard title="Informasi Lokasi" icon="map-marker-alt" description="Koordinat GPS lokasi pelanggan (opsional)">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <FormField label="Latitude" :error="form.errors.latitude">
                        <TextInput v-model="form.latitude" type="number" step="any" placeholder="-7.8014" :invalid="!!form.errors.latitude" />
                    </FormField>
                    <FormField label="Longitude" :error="form.errors.longitude">
                        <TextInput v-model="form.longitude" type="number" step="any" placeholder="110.3695" :invalid="!!form.errors.longitude" />
                    </FormField>
                    <FormField label="Sumber Koordinat">
                        <SelectInput v-model="form.coordinate_source" :options="sourceOptions" />
                    </FormField>
                    <div class="flex items-end">
                        <button
                            type="button"
                            :disabled="locating"
                            class="w-full rounded-lg bg-blue-600 px-4 py-2 text-sm text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                            @click="useCurrentLocation"
                        >
                            <i class="fas mr-2" :class="locating ? 'fa-spinner fa-spin' : 'fa-crosshairs'"></i>{{ locating ? 'Mendapatkan Lokasi...' : 'Ambil Lokasi Saat Ini' }}
                        </button>
                    </div>
                    <div v-if="form.latitude && form.longitude" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm md:col-span-2">
                        <p class="font-medium text-green-800"><i class="fas fa-check-circle mr-1"></i>Koordinat Valid</p>
                        <p class="text-green-700">Lokasi: {{ form.latitude }}, {{ form.longitude }}</p>
                        <a :href="`https://www.google.com/maps?q=${form.latitude},${form.longitude}`" target="_blank" rel="noopener" class="mt-1 inline-flex items-center text-blue-600 hover:text-blue-800">
                            <i class="fas fa-external-link-alt mr-1"></i>Lihat di Google Maps
                        </a>
                    </div>
                </div>
            </SectionCard>

            <SectionCard v-if="editing && canManageStatus" title="Manajemen Status" icon="tasks" description="Update status dan progress calon pelanggan">
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <FormField label="Status Calon Pelanggan" :error="form.errors.status">
                        <SelectInput v-model="form.status" :options="statusOptions" />
                    </FormField>
                    <FormField label="Progress Status" :error="form.errors.progress_status">
                        <SelectInput v-model="form.progress_status" :options="progressOptions" />
                    </FormField>
                </div>
                <p v-if="statusChanged" class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    <i class="fas fa-exclamation-triangle mr-1"></i>Perubahan status atau progress dapat mempengaruhi workflow calon pelanggan. Pastikan perubahan sudah sesuai
                    dengan kondisi aktual.
                </p>
            </SectionCard>

            <SectionCard v-if="editing" title="Riwayat Perubahan" icon="history" description="Catatan perubahan terakhir">
                <div class="space-y-1 text-sm text-gray-700">
                    <p><strong>Dibuat:</strong> {{ customer!.created_at ?? '-' }}</p>
                    <p><strong>Diperbarui:</strong> {{ customer!.updated_at ?? '-' }}</p>
                    <p><strong>Registrasi:</strong> {{ customer!.tanggal_registrasi ?? '-' }}</p>
                </div>
            </SectionCard>

            <SectionCard v-else title="Ringkasan Registrasi">
                <dl class="grid grid-cols-1 gap-4 text-sm md:grid-cols-3">
                    <div><dt class="text-gray-500">Reference ID:</dt><dd class="font-medium text-gray-900">{{ form.reff_id_pelanggan ? displayReffId(form.reff_id_pelanggan) : 'Belum diisi' }}</dd></div>
                    <div><dt class="text-gray-500">Status Awal:</dt><dd class="font-medium text-yellow-700">Pending Validation</dd></div>
                    <div><dt class="text-gray-500">Tanggal Registrasi:</dt><dd class="font-medium text-gray-900">{{ new Date().toLocaleDateString('id-ID') }}</dd></div>
                </dl>
                <div class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">
                    <p class="font-medium">Langkah Selanjutnya:</p>
                    <ul class="mt-1 list-inside list-disc">
                        <li>Pelanggan akan masuk status "Pending Validation"</li>
                        <li>Tracer akan memvalidasi data pelanggan</li>
                        <li>Setelah divalidasi, dapat memulai proses SK</li>
                    </ul>
                </div>
            </SectionCard>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex gap-3">
                    <button type="button" class="rounded-lg border border-gray-300 px-6 py-2 text-gray-700 hover:bg-gray-50" @click="reset">
                        {{ editing ? 'Reset Changes' : 'Reset Form' }}
                    </button>
                    <button v-if="editing" type="button" class="rounded-lg bg-gray-500 px-6 py-2 text-white hover:bg-gray-600" @click="cancel">Cancel</button>
                    <Link v-else href="/customers" class="rounded-lg bg-gray-500 px-6 py-2 text-white hover:bg-gray-600">Kembali</Link>
                </div>
                <button
                    type="submit"
                    :disabled="!canSubmit"
                    class="rounded-lg px-6 py-2 text-white transition-all disabled:cursor-not-allowed disabled:opacity-50"
                    :class="canSubmit ? 'bg-linear-to-r from-aergas-navy to-aergas-orange hover:shadow-lg' : 'bg-gray-400'"
                >
                    <i v-if="form.processing" class="fas fa-spinner fa-spin mr-2"></i>
                    {{ editing ? (form.processing ? 'Menyimpan...' : 'Update Calon Pelanggan') : form.processing ? 'Mendaftarkan...' : 'Daftarkan Calon Pelanggan' }}
                </button>
            </div>
        </form>
    </div>
</template>
