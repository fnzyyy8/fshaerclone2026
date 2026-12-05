<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { ref } from 'vue';
import SignatureStatusCard from '@/domains/tasks/components/SignatureStatusCard.vue';
import TaskPreviewModal from '@/domains/tasks/components/TaskPreviewModal.vue';
import TaskRow from '@/domains/tasks/components/TaskRow.vue';
import { useOfficerTasks } from '@/domains/tasks/composables/useOfficerTasks';
import type { OfficerTask } from '@/domains/tasks/types/task';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import SearchInput from '@/shared/components/ui/SearchInput.vue';

// /tugas-anda — was resources/views/tasks/index.blade.php.

const props = defineProps<{
    tasks: OfficerTask[];
    hasSignature: boolean;
    canCancelSignature: boolean;
    signatureUrl: string | null;
    userName: string;
}>();

setLayoutProps({ title: 'Tugas Anda' });

const { tasks, tab, type, search, signing, revokingId, pending, signed, selected, visible, allVisibleSelected, signLabel, sign, revoke } =
    useOfficerTasks(props.tasks, { hasSignature: props.hasSignature, userName: props.userName });

const previewId = ref<number | null>(null);
const previewTask = () => tasks.value.find((t) => t.id === previewId.value) ?? null;

const typeOptions = [
    { value: 'ba_sk', label: 'BA SK (Pelaksana Tugas)' },
    { value: 'ba_sr', label: 'BA SR (Pelaksana Tugas)' },
    { value: 'ba_mgrt', label: 'BA MGRT (Dibuat oleh)' },
];

const tabs = [
    { key: 'pending', label: 'Belum Ditandatangani', icon: 'fa-clock' },
    { key: 'signed', label: 'Sudah Ditandatangani', icon: 'fa-check-double' },
] as const;
</script>

<template>
    <Head title="Tugas Anda - Tanda Tangan Dokumen" />

    <div class="mx-auto max-w-6xl space-y-6">
        <div class="flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-xs sm:p-6 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-start gap-3.5">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-linear-to-br from-aergas-navy to-aergas-orange text-white shadow-xs">
                    <i class="fas fa-file-signature text-xl"></i>
                </div>
                <div>
                    <h2 class="text-lg font-bold text-gray-900 sm:text-xl">Penandatanganan Dokumen Berita Acara</h2>
                    <p class="mt-0.5 text-xs text-gray-600 sm:text-sm">
                        Daftar dokumen fungsi <strong>Dibuat oleh</strong> dan <strong>Pelaksana Tugas</strong> yang tanda tangan pelanggannya Anda ajukan.
                        Hanya Anda yang dapat menandatangani dokumen di daftar ini.
                    </p>
                </div>
            </div>
            <SignatureStatusCard :has-signature="hasSignature" :signature-url="signatureUrl" />
        </div>

        <div
            v-if="!hasSignature && pending.length > 0"
            class="flex flex-col justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900 sm:flex-row sm:items-center"
        >
            <div class="flex items-start gap-2.5 text-sm">
                <i class="fas fa-info-circle mt-0.5 shrink-0 text-amber-600"></i>
                <div>
                    Anda memiliki <strong>{{ pending.length }}</strong> dokumen menunggu tanda tangan. Silakan buat atau upload tanda tangan Anda di
                    <strong>My Profile</strong> terlebih dahulu agar dapat menandatangani dokumen secara otomatis.
                </div>
            </div>
            <a href="/me#signature-section" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-aergas-navy px-4 py-2 text-xs font-semibold text-white hover:bg-aergas-navy-dark sm:text-sm">
                <i class="fas fa-user-edit"></i> Buka My Profile
            </a>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
            <div class="flex flex-col justify-between gap-3 border-b border-gray-200 p-4 sm:p-5 lg:flex-row lg:items-center">
                <div class="inline-flex self-start rounded-xl bg-gray-100 p-1">
                    <button
                        v-for="item in tabs"
                        :key="item.key"
                        type="button"
                        class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition-all sm:text-sm"
                        :class="tab === item.key ? 'bg-white text-aergas-navy shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                        @click="tab = item.key"
                    >
                        <i class="fas" :class="item.icon"></i><span>{{ item.label }}</span>
                        <span
                            class="rounded-full px-2 py-0.5 text-xs"
                            :class="item.key === 'signed' ? 'bg-emerald-100 text-emerald-700' : pending.length > 0 ? 'bg-red-100 text-red-700' : 'bg-gray-200 text-gray-600'"
                        >
                            {{ item.key === 'pending' ? pending.length : signed.length }}
                        </span>
                    </button>
                </div>
                <div class="flex flex-col items-stretch gap-2.5 sm:flex-row sm:items-center">
                    <div class="sm:w-56"><FilterSelect v-model="type" :options="typeOptions" all-label="Semua Jenis BA" aria-label="Jenis BA" /></div>
                    <div class="sm:w-64"><SearchInput v-model="search" placeholder="Cari Reff ID / Nama pelanggan..." /></div>
                </div>
            </div>

            <div
                v-if="tab === 'pending' && pending.length > 0"
                class="flex flex-col justify-between gap-3 border-b border-aergas-navy/15 bg-aergas-light-blue/70 px-4 py-3.5 sm:flex-row sm:items-center sm:px-5"
            >
                <label class="inline-flex cursor-pointer items-center gap-2 select-none">
                    <input v-model="allVisibleSelected" type="checkbox" class="h-4 w-4 cursor-pointer rounded-sm accent-[#049BD5]" />
                    <span class="text-xs font-semibold text-gray-800 sm:text-sm">Pilih Semua ({{ selected.length }}/{{ pending.length }})</span>
                    <span class="hidden text-xs text-gray-600 md:inline">• Hapus centang pada dokumen yang belum ingin Anda tandatangani dulu.</span>
                </label>
                <button
                    type="button"
                    :disabled="!hasSignature || selected.length === 0 || signing"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-linear-to-r from-aergas-navy to-aergas-orange px-5 py-2.5 text-xs font-semibold text-white transition-all hover:shadow-md disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto sm:text-sm"
                    @click="sign([...selected])"
                >
                    <i class="fas" :class="signing ? 'fa-spinner fa-spin' : 'fa-signature'"></i><span>{{ signLabel }}</span>
                </button>
            </div>

            <div class="divide-y divide-gray-100">
                <div v-if="visible.length === 0" class="p-10 text-center sm:p-14">
                    <div
                        class="mx-auto mb-3 flex h-16 w-16 items-center justify-center rounded-full"
                        :class="tab === 'pending' ? 'bg-emerald-50 text-emerald-500' : 'bg-gray-100 text-gray-400'"
                    >
                        <i class="fas text-2xl" :class="tab === 'pending' ? 'fa-check-circle' : 'fa-folder-open'"></i>
                    </div>
                    <h3 class="text-base font-semibold text-gray-900">{{ tab === 'pending' ? 'Semua Dokumen Sudah Ditandatangani' : 'Belum Ada Riwayat Dokumen' }}</h3>
                    <p class="mx-auto mt-1 max-w-md text-xs text-gray-500 sm:text-sm">
                        {{
                            tab === 'pending'
                                ? 'Tidak ada dokumen Berita Acara yang menunggu tanda tangan Anda saat ini.'
                                : 'Dokumen yang telah Anda tandatangani sebagai Dibuat oleh / Pelaksana Tugas akan tampil di sini.'
                        }}
                    </p>
                </div>
                <TaskRow
                    v-for="task in visible"
                    :key="task.id"
                    v-model:selected="selected"
                    :task="task"
                    :can-revoke="canCancelSignature"
                    :revoking="revokingId === task.id"
                    @preview="previewId = task.id"
                    @revoke="revoke(task)"
                />
            </div>
        </div>

        <TaskPreviewModal
            v-model:selected="selected"
            :task="previewTask()"
            :has-signature="hasSignature"
            :signing="signing"
            @close="previewId = null"
            @sign="(id) => sign([id])"
        />
    </div>
</template>
