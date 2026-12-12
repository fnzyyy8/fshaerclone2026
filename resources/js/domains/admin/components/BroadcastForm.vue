<script setup lang="ts">
import { mdiBullhorn, mdiEye, mdiImageOutline, mdiInformationOutline, mdiSend } from '@mdi/js';
import { useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import RecipientPicker from '@/domains/admin/components/RecipientPicker.vue';
import type { BroadcastPreviewItem, BroadcastUserOption } from '@/domains/admin/types/broadcast';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import FormErrorSummary from '@/shared/components/form/FormErrorSummary.vue';
import type { FilterOption } from '@/shared/components/ui/FilterSelect.vue';

// "Broadcast Baru" form: text and/or image, display mode, duration, recipients.

defineProps<{ users: BroadcastUserOption[]; durations: FilterOption[] }>();
const emit = defineEmits<{ preview: [item: BroadcastPreviewItem] }>();

const form = useForm({
    title: '',
    message: '',
    image: null as File | null,
    display_mode: 'once',
    duration: '1d',
    expires_at: '',
    audience: 'all',
    recipients: [] as number[],
    send_push: false,
});

const imagePreview = ref<string | null>(null);
const canPreview = computed(() => form.message.trim() !== '' || imagePreview.value !== null);

/** v-file-input gives a File, an array (cleared: []) or null. */
function setImage(value: File | File[] | null | undefined): void {
    const file = Array.isArray(value) ? (value[0] ?? null) : (value ?? null);
    if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
    form.image = file;
    imagePreview.value = file ? URL.createObjectURL(file) : null;
}
onBeforeUnmount(() => imagePreview.value && URL.revokeObjectURL(imagePreview.value));

function submit(): void {
    form.transform((data) => ({
        ...data,
        expires_at: data.duration === 'custom' ? data.expires_at : null,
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

const modes = [
    { value: 'once', title: 'Sekali per akun', text: 'Tampil satu kali; setelah ditutup tidak muncul lagi. Dihapus otomatis setelah semua penerima melihatnya.' },
    { value: 'every_login', title: 'Setiap login', text: 'Tampil lagi setiap kali pengguna login, sampai masa tampil habis.' },
];

// Push notification to the JARS mobile app, or only the popup when the app or web is opened.
const notifyOptions = [
    { value: false, title: 'Cukup tampil saat dibuka', text: 'Popup muncul saat pengguna membuka web atau aplikasi JARS. Tidak ada notifikasi di HP.' },
    { value: true, title: 'Kirim juga notifikasi ke HP', text: 'Pengguna aplikasi JARS langsung mendapat notifikasi di HP, walaupun aplikasinya tertutup.' },
];
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="self-start shadow-xs xl:col-span-2">
        <form class="space-y-5 p-5" @submit.prevent="submit">
            <h2 class="flex items-center gap-2 text-lg font-semibold text-gray-900">
                <v-icon :icon="mdiBullhorn" color="secondary" size="22" /> Broadcast Baru
            </h2>
            <FormErrorSummary :errors="form.errors" title="Broadcast belum bisa dikirim:" />

            <div class="space-y-4">
                <v-text-field
                    v-model="form.title"
                    label="Judul (opsional)"
                    placeholder="Contoh: Libur Nasional"
                    maxlength="150"
                    counter="150"
                    persistent-counter
                    :error-messages="form.errors.title"
                />
                <v-textarea
                    v-model="form.message"
                    label="Pesan"
                    placeholder="Tulis pengumuman untuk pengguna..."
                    rows="5"
                    auto-grow
                    maxlength="2000"
                    counter="2000"
                    persistent-counter
                    :error-messages="form.errors.message"
                />

                <div>
                    <v-file-input
                        :model-value="form.image"
                        label="Gambar (opsional)"
                        accept="image/jpeg,image/png,image/webp"
                        :prepend-icon="''"
                        :prepend-inner-icon="mdiImageOutline"
                        hint="JPG, PNG, atau WEBP, maks 2 MB"
                        persistent-hint
                        clearable
                        :error-messages="form.errors.image"
                        @update:model-value="setImage"
                    />
                    <div v-if="imagePreview" class="mt-2 overflow-hidden rounded-lg border border-gray-200 bg-gray-50">
                        <img :src="imagePreview" alt="Pratinjau gambar" class="max-h-48 w-full object-contain" />
                    </div>
                </div>

                <v-alert type="info" variant="tonal" density="compact" :icon="mdiInformationOutline" class="text-xs">
                    Isi pesan, gambar, atau keduanya.
                </v-alert>
            </div>

            <div>
                <div class="mb-1 text-sm font-medium text-gray-700">Cara tampil</div>
                <v-radio-group v-model="form.display_mode" color="primary" density="compact" hide-details>
                    <v-radio v-for="mode in modes" :key="mode.value" :value="mode.value" class="mb-2 items-start">
                        <template #label>
                            <span class="text-sm text-gray-700"><span class="font-medium">{{ mode.title }}</span><br /><span class="text-gray-500">{{ mode.text }}</span></span>
                        </template>
                    </v-radio>
                </v-radio-group>
            </div>

            <div>
                <div class="mb-1 text-sm font-medium text-gray-700">Pemberitahuan</div>
                <v-radio-group v-model="form.send_push" color="primary" density="compact" hide-details>
                    <v-radio v-for="option in notifyOptions" :key="String(option.value)" :value="option.value" class="mb-2 items-start">
                        <template #label>
                            <span class="text-sm text-gray-700"><span class="font-medium">{{ option.title }}</span><br /><span class="text-gray-500">{{ option.text }}</span></span>
                        </template>
                    </v-radio>
                </v-radio-group>
            </div>

            <div class="space-y-3">
                <v-select
                    v-model="form.duration"
                    :items="durations"
                    item-title="label"
                    item-value="value"
                    label="Lama tampil"
                    hint="Dihitung sejak broadcast dibuat. Setelah berakhir, pesan, gambar, dan riwayat tampilnya dihapus otomatis."
                    persistent-hint
                    :error-messages="form.errors.duration"
                />
                <DatePickerField
                    v-if="form.duration === 'custom'"
                    v-model="form.expires_at"
                    with-time
                    label="Berakhir pada (WIB)"
                    :error-messages="form.errors.expires_at"
                />
            </div>

            <div class="space-y-2">
                <div class="text-sm font-medium text-gray-700">Penerima</div>
                <v-radio-group v-model="form.audience" inline color="primary" density="compact" hide-details>
                    <v-radio value="all" label="Semua akun aktif" class="mr-4" />
                    <v-radio value="selected" label="Pilih akun" />
                </v-radio-group>
                <RecipientPicker v-if="form.audience === 'selected'" v-model="form.recipients" :users="users" />
            </div>

            <div class="flex flex-col gap-2 sm:flex-row">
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
