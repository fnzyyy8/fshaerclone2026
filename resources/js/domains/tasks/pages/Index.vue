<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SignatureStatusCard from '@/domains/tasks/components/SignatureStatusCard.vue';
import TaskPreviewModal from '@/domains/tasks/components/TaskPreviewModal.vue';
import TaskRow from '@/domains/tasks/components/TaskRow.vue';
import { useOfficerTasks } from '@/domains/tasks/composables/useOfficerTasks';
import type { OfficerOption, OfficerSignature, OfficerTask } from '@/domains/tasks/types/task';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import SearchInput from '@/shared/components/ui/SearchInput.vue';
import SegmentedTabs, { type SegmentedTab } from '@/shared/components/ui/SegmentedTabs.vue';

// /tugas-anda — was resources/views/tasks/index.blade.php.

const props = defineProps<{
    tasks: OfficerTask[];
    officerSignatures: OfficerSignature[];
    /** Super admin only: officers to sign with, themselves first; empty for other accounts. */
    officerOptions: OfficerOption[];
    canCancelSignature: boolean;
    userName: string;
}>();

setLayoutProps({ title: 'Tugas Anda' });

const { tasks, officerId, tab, type, search, signing, revokingId, pending, signed, signable, officersWithoutSignature, selected, visible, allVisibleSelected, signLabel, sign, revoke } =
    useOfficerTasks(props.tasks, props.officerOptions);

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

// Tabs with their counts (red while documents wait for a signature).
const tabItems = computed<SegmentedTab<(typeof tabs)[number]['key']>[]>(() =>
    tabs.map((item) => ({
        ...item,
        count: item.key === 'pending' ? pending.value.length : signed.value.length,
        countClass: item.key === 'signed' ? 'bg-emerald-100 text-emerald-700' : pending.value.length > 0 ? 'bg-red-100 text-red-700' : 'bg-gray-200 text-gray-600',
    })),
);
</script>

<template>
    <Head title="Tugas Anda - Tanda Tangan Dokumen" />

    <div class="space-y-6">
        <v-card variant="flat" rounded="xl" border class="flex! flex-col gap-4 p-5! sm:p-6! lg:flex-row lg:items-center lg:justify-between shadow-xs">
            <div class="flex items-start gap-3.5">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-linear-to-br from-aergas-navy to-aergas-orange text-white shadow-xs">
                    <i class="fas fa-file-signature text-xl"></i>
                </div>
                <div>
                    <h2 class="text-lg font-bold text-gray-900 sm:text-xl">Penandatanganan Dokumen Berita Acara</h2>
                    <p class="mt-0.5 text-xs text-gray-600 sm:text-sm">
                        Daftar dokumen fungsi <strong>Dibuat oleh</strong> dan <strong>Pelaksana Tugas</strong> yang tanda tangan pelanggannya Anda ajukan.
                        <template v-if="officerOptions.length">Pilih petugas yang tanda tangannya dibubuhkan, termasuk Anda sendiri.</template>
                        <template v-else>Hanya Anda yang dapat menandatangani dokumen di daftar ini.</template>
                    </p>
                </div>
            </div>
            <SignatureStatusCard v-model:officer-id="officerId" :officers="officerSignatures" :options="officerOptions" />
        </v-card>

        <!-- Each document is signed with its officer's profile signature: list who has none yet. -->
        <div
            v-if="officersWithoutSignature.length > 0"
            class="flex flex-col justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-900 sm:flex-row sm:items-center"
        >
            <div class="flex items-start gap-2.5 text-sm">
                <i class="fas fa-exclamation-triangle mt-0.5 shrink-0 text-amber-600"></i>
                <div>
                    Petugas belum punya tanda tangan: <strong>{{ officersWithoutSignature.join(', ') }}</strong>.
                    Dokumen mereka belum bisa ditandatangani. Minta petugas mendaftarkan tanda tangan di <strong>My Profile</strong> (web)
                    atau <strong>Tanda Tangan Saya</strong> (aplikasi).
                </div>
            </div>
            <v-btn v-if="officersWithoutSignature.includes(userName)" href="/me#signature-section" size="small" color="primary" variant="flat" class="shrink-0">
                <i class="fas fa-user-edit"></i> Buka My Profile
            </v-btn>
        </div>

        <v-card variant="flat" rounded="xl" border class="overflow-hidden! shadow-xs">
            <div class="flex flex-col justify-between gap-3 border-b border-gray-200 p-4 sm:p-5 lg:flex-row lg:items-center">
                <SegmentedTabs v-model="tab" :tabs="tabItems" class="self-start" />
                <div class="flex flex-col items-stretch gap-2.5 sm:flex-row sm:items-center">
                    <div class="sm:w-56"><FilterSelect v-model="type" :options="typeOptions" all-label="Semua Jenis BA" aria-label="Jenis BA" /></div>
                    <div class="sm:w-64"><SearchInput v-model="search" placeholder="Cari Reff ID / Nama pelanggan..." /></div>
                </div>
            </div>

            <div
                v-if="tab === 'pending' && signable.length > 0"
                class="flex flex-col justify-between gap-3 border-b border-aergas-navy/15 bg-aergas-light-blue/70 px-4 py-3.5 sm:flex-row sm:items-center sm:px-5"
            >
                <v-checkbox v-model="allVisibleSelected" color="primary" density="compact" hide-details>
                    <template #label>
                        <span class="text-xs font-semibold text-gray-800 sm:text-sm">Pilih Semua ({{ selected.length }}/{{ signable.length }})</span>
                        <span class="ml-2 hidden text-xs text-gray-600 md:inline">• Hapus centang pada dokumen yang belum ingin Anda tandatangani dulu.</span>
                    </template>
                </v-checkbox>
                <v-btn :disabled="selected.length === 0" :loading="signing" color="primary" variant="flat" class="w-full sm:w-auto" @click="sign([...selected])">
                    <i class="fas fa-signature mr-2"></i>{{ signLabel }}
                </v-btn>
            </div>

            <!-- Column heads of TaskRow (wide screens). -->
            <div
                v-if="visible.length > 0"
                class="hidden grid-cols-[2rem_minmax(0,0.9fr)_minmax(0,1.4fr)_minmax(0,0.9fr)_auto] gap-x-3 border-b border-gray-200 bg-gray-50 px-5 py-2 text-xs font-semibold tracking-wide text-gray-500 uppercase lg:grid"
            >
                <span></span>
                <span>Dokumen</span>
                <span>Pelanggan</span>
                <span>Tanda Tangan</span>
                <span class="text-right">Aksi</span>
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
        </v-card>

        <TaskPreviewModal
            v-model:selected="selected"
            :task="previewTask()"
            :signing="signing"
            @close="previewId = null"
            @sign="(id) => sign([id])"
        />
    </div>
</template>
