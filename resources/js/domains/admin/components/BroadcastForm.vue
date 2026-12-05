<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import RecipientPicker from '@/domains/admin/components/RecipientPicker.vue';
import type { BroadcastPreviewItem, BroadcastUserOption } from '@/domains/admin/types/broadcast';
import FormErrorSummary from '@/shared/components/form/FormErrorSummary.vue';
import SelectInput from '@/shared/components/form/SelectInput.vue';
import TextareaInput from '@/shared/components/form/TextareaInput.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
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
});

const imagePreview = ref<string | null>(null);
const imageInput = ref<HTMLInputElement | null>(null);
const canPreview = computed(() => form.message.trim() !== '' || imagePreview.value !== null);

function setImage(file: File | null): void {
    if (imagePreview.value) URL.revokeObjectURL(imagePreview.value);
    form.image = file;
    imagePreview.value = file ? URL.createObjectURL(file) : null;
    if (!file && imageInput.value) imageInput.value.value = '';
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
</script>

<template>
    <form class="space-y-5 self-start rounded-xl border border-gray-200 bg-white p-5 shadow-sm xl:col-span-2" @submit.prevent="submit">
        <h2 class="flex items-center gap-2 text-lg font-semibold text-gray-900"><i class="fas fa-bullhorn text-aergas-orange"></i> Broadcast Baru</h2>
        <FormErrorSummary :errors="form.errors" title="Broadcast belum bisa dikirim:" />

        <div class="space-y-4">
            <label class="block">
                <span class="mb-1 flex items-baseline justify-between">
                    <span class="text-sm font-medium text-gray-700">Judul <span class="font-normal text-gray-400">(opsional)</span></span>
                    <span class="text-xs text-gray-400">{{ form.title.length }} / 150</span>
                </span>
                <TextInput v-model="form.title" maxlength="150" placeholder="Contoh: Libur Nasional" />
            </label>
            <label class="block">
                <span class="mb-1 flex items-baseline justify-between">
                    <span class="text-sm font-medium text-gray-700">Pesan</span>
                    <span class="text-xs text-gray-400">{{ form.message.length }} / 2000</span>
                </span>
                <TextareaInput v-model="form.message" rows="5" maxlength="2000" class="min-h-28" placeholder="Tulis pengumuman untuk pengguna..." />
            </label>

            <div>
                <span class="mb-1 block text-sm font-medium text-gray-700">Gambar <span class="font-normal text-gray-400">(opsional)</span></span>
                <label
                    v-if="!imagePreview"
                    class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border-2 border-dashed border-gray-300 px-4 py-6 text-center transition-colors hover:border-aergas-orange hover:bg-aergas-light-blue/40"
                >
                    <i class="fas fa-image text-2xl text-gray-400"></i>
                    <span class="text-sm font-medium text-gray-700">Klik untuk memilih gambar</span>
                    <span class="text-xs text-gray-500">JPG, PNG, atau WEBP, maks 2 MB</span>
                    <input ref="imageInput" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="setImage(($event.target as HTMLInputElement).files?.[0] ?? null)" />
                </label>
                <div v-else class="relative overflow-hidden rounded-lg border border-gray-200 bg-gray-50">
                    <img :src="imagePreview" alt="Pratinjau gambar" class="max-h-48 w-full object-contain" />
                    <button type="button" title="Hapus gambar" aria-label="Hapus gambar" class="absolute top-2 right-2 inline-flex h-8 w-8 items-center justify-center rounded-full bg-gray-900/70 text-white hover:bg-gray-900" @click="setImage(null)">
                        <i class="fas fa-times text-sm"></i>
                    </button>
                    <p class="truncate border-t border-gray-200 px-3 py-1.5 text-xs text-gray-600">{{ form.image?.name }}</p>
                </div>
            </div>
            <p class="text-xs text-gray-500"><i class="fas fa-info-circle mr-1"></i>Isi pesan, gambar, atau keduanya.</p>
        </div>

        <fieldset class="space-y-2">
            <legend class="mb-1 text-sm font-medium text-gray-700">Cara tampil</legend>
            <label v-for="mode in modes" :key="mode.value" class="flex items-start gap-2 text-sm text-gray-700">
                <input v-model="form.display_mode" type="radio" :value="mode.value" class="mt-0.5 text-aergas-orange focus:ring-aergas-orange" />
                <span><span class="font-medium">{{ mode.title }}</span><br /><span class="text-gray-500">{{ mode.text }}</span></span>
            </label>
        </fieldset>

        <div class="space-y-2">
            <label class="block text-sm font-medium text-gray-700">Lama tampil</label>
            <SelectInput v-model="form.duration" :options="durations" />
            <label v-if="form.duration === 'custom'" class="block">
                <span class="mb-1 block text-xs text-gray-500">Berakhir pada (WIB)</span>
                <TextInput v-model="form.expires_at" type="datetime-local" />
            </label>
            <p class="text-xs text-gray-500">Dihitung sejak broadcast dibuat. Setelah berakhir, pesan, gambar, dan riwayat tampilnya dihapus otomatis.</p>
        </div>

        <fieldset class="space-y-2">
            <legend class="mb-1 text-sm font-medium text-gray-700">Penerima</legend>
            <div class="flex gap-4 text-sm text-gray-700">
                <label class="flex items-center gap-2"><input v-model="form.audience" type="radio" value="all" class="text-aergas-orange focus:ring-aergas-orange" /> Semua akun aktif</label>
                <label class="flex items-center gap-2"><input v-model="form.audience" type="radio" value="selected" class="text-aergas-orange focus:ring-aergas-orange" /> Pilih akun</label>
            </div>
            <RecipientPicker v-if="form.audience === 'selected'" v-model="form.recipients" :users="users" />
        </fieldset>

        <div class="flex flex-col gap-2 sm:flex-row">
            <button
                type="button"
                :disabled="!canPreview"
                title="Lihat tampilan popup tanpa mengirim"
                class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto"
                @click="emit('preview', { title: form.title, message: form.message, image: imagePreview })"
            >
                <i class="fas fa-eye"></i> Preview
            </button>
            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex flex-1 items-center justify-center gap-2 rounded-lg bg-linear-to-r from-aergas-navy to-aergas-orange px-4 py-2.5 text-sm font-medium text-white transition-all duration-300 hover:shadow-lg disabled:opacity-60"
            >
                <i class="fas fa-paper-plane"></i> Kirim Broadcast
            </button>
        </div>
    </form>
</template>
