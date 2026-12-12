<script setup lang="ts">
import { mdiBullhornOutline } from '@mdi/js';
import { Head, router, setLayoutProps } from '@inertiajs/vue3';
import { ref } from 'vue';
import BroadcastForm from '@/domains/admin/components/BroadcastForm.vue';
import BroadcastListItem from '@/domains/admin/components/BroadcastListItem.vue';
import BroadcastPreviewModal from '@/domains/admin/components/BroadcastPreviewModal.vue';
import type { BroadcastPreviewItem, BroadcastProjectOption, BroadcastRow, BroadcastUserOption } from '@/domains/admin/types/broadcast';
import type { FilterOption } from '@/shared/components/ui/FilterSelect.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import { useConfirm } from '@/shared/composables/useConfirm';

// /admin/broadcasts — was resources/views/admin/broadcasts/index.blade.php.

const props = defineProps<{
    broadcastList: BroadcastRow[];
    users: BroadcastUserOption[];
    projects: BroadcastProjectOption[];
    durations: FilterOption[];
    canTargetAll: boolean;
}>();

setLayoutProps({ title: 'Broadcasting' });

const { confirm } = useConfirm();
const preview = ref<BroadcastPreviewItem | null>(null);

async function destroy(broadcast: BroadcastRow): Promise<void> {
    const ok = await confirm({
        title: 'Hapus broadcast?',
        text: 'Hapus broadcast ini? Pesan, gambar, dan riwayat tampilnya ikut dihapus.',
        confirmText: 'Hapus',
        variant: 'danger',
    });
    if (ok) router.delete(`/admin/broadcasts/${broadcast.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Broadcasting" />

    <div class="space-y-6">
        <PageHeader
            title="Broadcasting"
            :subtitle="
                props.canTargetAll
                    ? 'Kirim pesan teks atau gambar yang tampil sebagai popup saat pengguna membuka aplikasi'
                    : 'Kirim pengumuman ke anggota proyek Anda; tampil sebagai popup saat mereka membuka aplikasi'
            "
        />

        <v-alert v-if="!props.canTargetAll && projects.length === 0" type="warning" variant="tonal" density="compact">
            Akun Anda belum terhubung ke proyek mana pun, jadi belum bisa mengirim broadcast. Hubungi super admin.
        </v-alert>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-5">
            <BroadcastForm :users="users" :projects="projects" :durations="durations" :can-target-all="canTargetAll" @preview="(item) => (preview = item)" />

            <v-card variant="flat" rounded="xl" border class="self-start shadow-xs xl:col-span-3">
                <div class="flex items-center justify-between px-5 py-4">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900">Broadcast Aktif</h2>
                        <p v-if="!props.canTargetAll" class="text-xs text-gray-500">Broadcast untuk proyek Anda, kecuali kiriman super admin.</p>
                    </div>
                    <v-chip size="small" variant="tonal" color="neutral">{{ broadcastList.length }} pesan</v-chip>
                </div>
                <v-divider class="border-gray-200" opacity="1" />
                <template v-for="(broadcast, index) in broadcastList" :key="broadcast.id">
                    <v-divider v-if="index > 0" class="border-gray-100" opacity="1" />
                    <BroadcastListItem :broadcast="broadcast" @preview="preview = broadcast" @delete="destroy(broadcast)" />
                </template>
                <div v-if="broadcastList.length === 0" class="px-5 py-12 text-center text-sm text-gray-500">
                    <v-icon :icon="mdiBullhornOutline" size="36" class="mb-3 text-gray-300" />
                    <div>Belum ada broadcast aktif.</div>
                </div>
            </v-card>
        </div>

        <BroadcastPreviewModal v-model="preview" />
    </div>
</template>
