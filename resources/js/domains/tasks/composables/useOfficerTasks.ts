import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { revokeTask, signTasks } from '@/domains/tasks/services/taskApi';
import type { OfficerTask, TaskListResponse, TaskTab } from '@/domains/tasks/types/task';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// State of the "Tugas Anda" page: tabs, filters, selection, sign and revoke.

export function useOfficerTasks(initial: OfficerTask[], options: { hasSignature: boolean; userName: string }) {
    const { confirm } = useConfirm();
    const toast = useToast();

    const tasks = ref<OfficerTask[]>(initial);
    const tab = ref<TaskTab>('pending');
    const type = ref('');
    const search = ref('');
    const signing = ref(false);
    const revokingId = ref<number | null>(null);

    const pending = computed(() => tasks.value.filter((t) => !t.officer_signed));
    const signed = computed(() => tasks.value.filter((t) => t.officer_signed));

    // Every pending document starts selected, so one click signs them all.
    const selected = ref<number[]>(pending.value.map((t) => t.id));

    const visible = computed(() => {
        const q = search.value.trim().toLowerCase();
        return (tab.value === 'pending' ? pending.value : signed.value).filter(
            (t) =>
                (!type.value || t.ba_type === type.value) &&
                (!q || [t.reff_id_pelanggan, t.nama_pelanggan, t.ba_short_label, t.function_label].some((v) => (v ?? '').toLowerCase().includes(q))),
        );
    });

    const visiblePendingIds = computed(() => visible.value.filter((t) => !t.officer_signed).map((t) => t.id));

    const allVisibleSelected = computed({
        get: () => visiblePendingIds.value.length > 0 && visiblePendingIds.value.every((id) => selected.value.includes(id)),
        set: (checked: boolean) => {
            const ids = new Set(visiblePendingIds.value);
            selected.value = checked ? [...new Set([...selected.value, ...ids])] : selected.value.filter((id) => !ids.has(id));
        },
    });

    const signLabel = computed(() => {
        const count = selected.value.length;
        const total = pending.value.length;
        if (signing.value) return 'Menandatangani...';
        if (count === 0) return 'Pilih Dokumen untuk Ditandatangani';
        return count === total ? `Tanda Tangani Semua (${count} Dokumen)` : `Tanda Tangani Terpilih (${count} dari ${total})`;
    });

    function apply(result: TaskListResponse, fallback: string): boolean {
        if (!result.success) {
            toast.error(result.message ?? fallback);
            return false;
        }
        tasks.value = result.tasks ?? [];
        selected.value = pending.value.map((t) => t.id);
        // Refresh the sidebar "Tugas Anda" dot.
        router.reload({ only: ['layout'] });
        return true;
    }

    async function sign(ids: number[]): Promise<boolean> {
        if (!options.hasSignature) {
            toast.warning('Silakan atur tanda tangan Anda di My Profile terlebih dahulu.');
            return false;
        }
        if (ids.length === 0) {
            toast.warning('Pilih minimal satu dokumen untuk ditandatangani.');
            return false;
        }
        const ok = await confirm({
            title: 'Konfirmasi Tanda Tangan',
            text: `Bubuhkan tanda tangan Anda (${options.userName}) pada ${ids.length} dokumen yang dipilih?`,
            confirmText: 'Ya, Tandatangani',
            cancelText: 'Batal',
        });
        if (!ok) return false;

        signing.value = true;
        const result = await signTasks(ids);
        signing.value = false;
        if (!apply(result, 'Gagal menandatangani dokumen.')) return false;
        toast.success(result.message ?? 'Dokumen berhasil ditandatangani.');
        return true;
    }

    async function revoke(task: OfficerTask): Promise<void> {
        const ok = await confirm({
            title: `Batalkan TTD ${task.function_label}?`,
            text: `Tanda tangan ${task.function_label} untuk ${task.ba_short_label} (${task.nama_pelanggan}) akan dibatalkan dan kembali ke daftar Belum Ditandatangani.`,
            confirmText: 'Ya, Batalkan',
            cancelText: 'Tutup',
            variant: 'danger',
        });
        if (!ok) return;

        revokingId.value = task.id;
        const result = await revokeTask(task);
        revokingId.value = null;
        if (apply(result, 'Gagal membatalkan tanda tangan.')) toast.success(result.message ?? 'Tanda tangan berhasil dibatalkan.');
    }

    return { tasks, tab, type, search, signing, revokingId, pending, signed, selected, visible, allVisibleSelected, signLabel, sign, revoke };
}
