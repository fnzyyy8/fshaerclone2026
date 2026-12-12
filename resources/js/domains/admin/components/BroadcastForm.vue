<script setup lang="ts">
import {
    mdiAccountCheckOutline,
    mdiAccountGroupOutline,
    mdiBellOffOutline,
    mdiBellRingOutline,
    mdiBriefcaseOutline,
    mdiBullhorn,
    mdiEye,
    mdiLoginVariant,
    mdiNumeric1CircleOutline,
    mdiSend,
} from '@mdi/js';
import { useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ChoiceCards, { type ChoiceOption } from '@/domains/admin/components/ChoiceCards.vue';
import RecipientPicker from '@/domains/admin/components/RecipientPicker.vue';
import type { BroadcastPreviewItem, BroadcastProjectOption, BroadcastUserOption } from '@/domains/admin/types/broadcast';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import FormErrorSummary from '@/shared/components/form/FormErrorSummary.vue';
import PhotoUploadField from '@/shared/components/photo/PhotoUploadField.vue';
import type { FilterOption } from '@/shared/components/ui/FilterSelect.vue';

// "Broadcast Baru" form in three parts: message, recipients, display settings.
// A super admin may address everyone; an admin only the projects they belong to
// (the server checks this again in StoreBroadcastRequest).

type Audience = 'all' | 'projects' | 'selected';

const props = defineProps<{
    users: BroadcastUserOption[];
    projects: BroadcastProjectOption[];
    durations: FilterOption[];
    canTargetAll: boolean;
}>();
const emit = defineEmits<{ preview: [item: BroadcastPreviewItem] }>();

const form = useForm({
    title: '',
    message: '',
    image: null as File | null,
    display_mode: 'once',
    duration: '1d',
    expires_at: '',
    audience: (props.canTargetAll ? 'all' : 'projects') as Audience,
    // An admin with a single project has nothing to choose.
    project_ids: (!props.canTargetAll && props.projects.length === 1 ? [props.projects[0].id] : []) as number[],
    recipients: [] as number[],
    send_push: false,
});

const imagePreview = ref<string | null>(null);
const canPreview = computed(() => form.message.trim() !== '' || imagePreview.value !== null);

function setImage(file: File | null): void {
    if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
    form.image = file;
    imagePreview.value = file ? URL.createObjectURL(file) : null;
}
onBeforeUnmount(() => imagePreview.value && URL.revokeObjectURL(imagePreview.value));

// ---------------------------------------------------------------- recipients

const audienceOptions = computed<ChoiceOption<Audience>[]>(() => [
    ...(props.canTargetAll
        ? [{ value: 'all' as const, title: 'Semua akun', text: 'Setiap akun aktif di semua proyek.', icon: mdiAccountGroupOutline }]
        : []),
    { value: 'projects', title: 'Per proyek', text: 'Semua anggota proyek yang dipilih, termasuk anggota baru.', icon: mdiBriefcaseOutline },
    { value: 'selected', title: 'Pilih akun', text: 'Hanya akun yang Anda centang.', icon: mdiAccountCheckOutline },
]);

const showProjects = computed(() => form.audience !== 'all');
// A super admin may pick accounts from every project; the project field then only filters the list.
const projectsOptional = computed(() => props.canTargetAll && form.audience === 'selected');

const pickableUsers = computed(() => {
    if (form.project_ids.length === 0) return projectsOptional.value ? props.users : [];
    const chosen = new Set(form.project_ids);
    return props.users.filter((user) => user.project_ids.some((id) => chosen.has(id)));
});

// Drop picked accounts that are no longer in the list after the projects change.
watch(pickableUsers, (users) => {
    const allowed = new Set(users.map((user) => user.id));
    form.recipients = form.recipients.filter((id) => allowed.has(id));
});

const projectErrors = computed(() => form.errors.project_ids ?? Object.entries(form.errors).find(([key]) => key.startsWith('project_ids.'))?.[1]);

// ---------------------------------------------------------------- display

const modes: ChoiceOption<string>[] = [
    { value: 'once', title: 'Sekali per akun', text: 'Tidak muncul lagi setelah ditutup.', icon: mdiNumeric1CircleOutline },
    { value: 'every_login', title: 'Setiap login', text: 'Muncul lagi setiap login, sampai masa tampil habis.', icon: mdiLoginVariant },
];

// Push notification to the JARS mobile app, or only the popup when the app or web is opened.
const notifyOptions: ChoiceOption<boolean>[] = [
    { value: false, title: 'Popup saja', text: 'Muncul saat web atau aplikasi JARS dibuka.', icon: mdiBellOffOutline },
    { value: true, title: 'Popup + notifikasi HP', text: 'Pengguna JARS langsung dapat notifikasi, walau aplikasi tertutup.', icon: mdiBellRingOutline },
];

const today = new Date().toISOString().slice(0, 10);

function submit(): void {
    form.transform((data) => ({
        ...data,
        expires_at: data.duration === 'custom' ? data.expires_at : null,
        project_ids: data.audience === 'all' ? [] : data.project_ids,
        recipients: data.audience === 'selected' ? data.recipients : [],
    })).post('/admin/broadcasts', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            setImage(null);
        },
    });
}
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="self-start shadow-xs xl:col-span-2">
        <form @submit.prevent="submit">
            <div class="flex items-center gap-3 px-5 py-4">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-secondary/10">
                    <v-icon :icon="mdiBullhorn" color="secondary" size="20" />
                </span>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Broadcast Baru</h2>
                    <p class="text-xs text-gray-500">Isi pesan, gambar, atau keduanya.</p>
                </div>
            </div>
            <v-divider class="border-gray-200" opacity="1" />

            <div class="space-y-6 p-5">
                <FormErrorSummary :errors="form.errors" title="Broadcast belum bisa dikirim:" />

                <section class="space-y-4">
                    <h3 class="text-xs font-semibold tracking-wide text-gray-500 uppercase">Isi pesan</h3>
                    <v-text-field
                        v-model="form.title"
                        label="Judul (opsional)"
                        placeholder="Contoh: Libur Nasional"
                        maxlength="150"
                        :error-messages="form.errors.title"
                    />
                    <v-textarea
                        v-model="form.message"
                        label="Pesan"
                        placeholder="Tulis pengumuman untuk pengguna..."
                        rows="4"
                        auto-grow
                        maxlength="2000"
                        counter="2000"
                        :error-messages="form.errors.message"
                    />
                    <PhotoUploadField
                        :model-value="form.image"
                        label="Gambar (opsional)"
                        field="broadcast_image"
                        :accept="['image/jpeg', 'image/png', 'image/webp']"
                        :max-size-mb="2"
                        hint="Maks 2 MB"
                        compact
                        :error-messages="form.errors.image"
                        @update:model-value="setImage"
                    />
                </section>

                <section class="space-y-3">
                    <h3 class="text-xs font-semibold tracking-wide text-gray-500 uppercase">Penerima</h3>
                    <ChoiceCards v-model="form.audience" name="audience" :options="audienceOptions" :columns="audienceOptions.length === 3 ? 1 : 2" />

                    <v-autocomplete
                        v-if="showProjects"
                        v-model="form.project_ids"
                        :items="projects"
                        item-title="name"
                        item-value="id"
                        :label="projectsOptional ? 'Filter proyek (opsional)' : 'Proyek'"
                        :placeholder="projectsOptional ? 'Semua proyek' : 'Pilih proyek'"
                        no-data-text="Tidak ada proyek"
                        multiple
                        chips
                        closable-chips
                        clearable
                        :error-messages="projectErrors"
                        data-field="project_ids"
                    />

                    <template v-if="form.audience === 'selected'">
                        <RecipientPicker v-if="pickableUsers.length > 0" v-model="form.recipients" :users="pickableUsers" />
                        <p v-else class="rounded-lg border border-dashed border-gray-300 px-3 py-4 text-center text-sm text-gray-500">
                            Pilih proyek dulu untuk melihat akunnya.
                        </p>
                        <p v-if="form.errors.recipients" class="text-xs text-red-600">{{ form.errors.recipients }}</p>
                    </template>
                </section>

                <section class="space-y-4">
                    <h3 class="text-xs font-semibold tracking-wide text-gray-500 uppercase">Pengaturan tampil</h3>
                    <div class="space-y-2">
                        <div class="text-sm font-medium text-gray-700">Cara tampil</div>
                        <ChoiceCards v-model="form.display_mode" name="display_mode" :options="modes" />
                    </div>
                    <div class="space-y-2">
                        <div class="text-sm font-medium text-gray-700">Pemberitahuan</div>
                        <ChoiceCards v-model="form.send_push" name="send_push" :options="notifyOptions" />
                    </div>
                    <div class="grid gap-3" :class="{ 'sm:grid-cols-2': form.duration === 'custom' }">
                        <v-select
                            v-model="form.duration"
                            :items="durations"
                            item-title="label"
                            item-value="value"
                            label="Lama tampil"
                            :error-messages="form.errors.duration"
                        />
                        <DatePickerField
                            v-if="form.duration === 'custom'"
                            v-model="form.expires_at"
                            with-time
                            :min="today"
                            label="Berakhir pada (WIB)"
                            :error-messages="form.errors.expires_at"
                        />
                    </div>
                    <p class="-mt-2 text-xs text-gray-500">Setelah berakhir, pesan, gambar, dan riwayat tampilnya dihapus otomatis.</p>
                </section>
            </div>

            <v-divider class="border-gray-200" opacity="1" />
            <div class="flex flex-col gap-2 p-5 sm:flex-row">
                <v-btn
                    variant="outlined"
                    color="neutral"
                    height="42"
                    :prepend-icon="mdiEye"
                    :disabled="!canPreview"
                    title="Lihat tampilan popup tanpa mengirim"
                    @click="emit('preview', { title: form.title, message: form.message, image: imagePreview })"
                >
                    Preview
                </v-btn>
                <v-btn type="submit" color="primary" variant="flat" height="42" class="flex-1" :prepend-icon="mdiSend" :loading="form.processing">
                    Kirim Broadcast
                </v-btn>
            </div>
        </form>
    </v-card>
</template>
