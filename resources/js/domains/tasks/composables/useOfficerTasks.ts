import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { revokeTask, signTasks } from '@/domains/tasks/services/taskApi';
import type { OfficerOption, OfficerTask, TaskListResponse, TaskTab } from '@/domains/tasks/types/task';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// State of the "Tugas Anda" page: tabs, filters, selection, sign and revoke.
// A super admin may choose the officer who signs (options); null keeps each module's officer.

export function useOfficerTasks(initial: OfficerTask[], options: OfficerOption[] = []) {
    const { confirm } = useConfirm();
    const toast = useToast();

    const raw = ref<OfficerTask[]>(initial);
    const officerId = ref<number | null>(null);
    const chosen = computed(() => options.find((o) => o.id === officerId.value) ?? null);

    // Pending documents show the chosen officer, who signs only the modules of their roles.
    const tasks = computed<OfficerTask[]>(() => {
        const officer = chosen.value;
        if (!officer) return raw.value;
        return raw.value.map((t) => {
            if (t.officer_signed) return t;
            const allowed = officer.is_self || (t.module !== null && officer.modules.includes(t.module));
            return {
                ...t,
                officer_id: officer.id,
                officer_name: officer.name,
                officer_has_signature: allowed && officer.signature !== null,
                officer_note: allowed ? undefined : 'bukan petugas modul ini',
            };
        });
    });
    const tab = ref<TaskTab>('pending');
    const type = ref('');
    const search = ref('');
    const signing = ref(false);
    const revokingId = ref<number | null>(null);

    const pending = computed(() => tasks.value.filter((t) => !t.officer_signed));
    const signed = computed(() => tasks.value.filter((t) => t.officer_signed));
    // Pending documents whose officer has a profile signature: only those can be signed.
    const signable = computed(() => pending.value.filter((t) => t.officer_has_signature));
    /** Officers of pending documents who still have no signature (told to the super admin). */
    const officersWithoutSignature = computed(() => [
        ...new Set(pending.value.filter((t) => !t.officer_has_signature && !t.officer_note).map((t) => t.officer_name)),
    ]);

    // Every signable document starts selected, so one click signs them all.
    const selected = ref<number[]>(signable.value.map((t) => t.id));
    watch(officerId, () => (selected.value = signable.value.map((t) => t.id)));

    const visible = computed(() => {
        const q = search.value.trim().toLowerCase();
        return (tab.value === 'pending' ? pending.value : signed.value).filter(
            (t) =>
                (!type.value || t.ba_type === type.value) &&
                (!q || [t.reff_id_pelanggan, t.nama_pelanggan, t.ba_short_label, t.function_label].some((v) => (v ?? '').toLowerCase().includes(q))),
        );
    });

    const visiblePendingIds = computed(() => visible.value.filter((t) => !t.officer_signed && t.officer_has_signature).map((t) => t.id));

    const allVisibleSelected = computed({
        get: () => visiblePendingIds.value.length > 0 && visiblePendingIds.value.every((id) => selected.value.includes(id)),
        set: (checked: boolean) => {
            const ids = new Set(visiblePendingIds.value);
            selected.value = checked ? [...new Set([...selected.value, ...ids])] : selected.value.filter((id) => !ids.has(id));
        },
    });

    const signLabel = computed(() => {
        const count = selected.value.length;
        const total = signable.value.length;
        if (signing.value) return 'Menandatangani...';
        if (count === 0) return 'Pilih Dokumen untuk Ditandatangani';
        return count === total ? `Tanda Tangani Semua (${count} Dokumen)` : `Tanda Tangani Terpilih (${count} dari ${total})`;
    });

    function apply(result: TaskListResponse, fallback: string): boolean {
        if (!result.success) {
            toast.error(result.message ?? fallback);
            return false;
        }
        raw.value = result.tasks ?? [];
        selected.value = signable.value.map((t) => t.id);
        // Refresh the sidebar "Tugas Anda" dot.
        router.reload({ only: ['layout'] });
        return true;
    }

    async function sign(ids: number[]): Promise<boolean> {
        if (ids.length === 0) {
            toast.warning('Pilih minimal satu dokumen untuk ditandatangani.');
            return false;
        }
        const ok = await confirm({
            title: 'Konfirmasi Tanda Tangan',
            text: chosen.value
                ? `Bubuhkan tanda tangan ${chosen.value.name} pada ${ids.length} dokumen yang dipilih?`
                : `Bubuhkan tanda tangan petugas masing-masing dokumen pada ${ids.length} dokumen yang dipilih?`,
            confirmText: 'Ya, Tandatangani',
            cancelText: 'Batal',
        });
        if (!ok) return false;

        signing.value = true;
        const result = await signTasks(ids, officerId.value);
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

    return { tasks, officerId, tab, type, search, signing, revokingId, pending, signed, signable, officersWithoutSignature, selected, visible, allVisibleSelected, signLabel, sign, revoke };
}
