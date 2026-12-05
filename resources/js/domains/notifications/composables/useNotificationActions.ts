import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { notificationApi } from '@/domains/notifications/services/notificationApi';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// Mark as read / mark all / delete, with confirm + toast, then a partial
// reload of the page data (list, stats, header bell) instead of a full reload.

const RELOAD_PROPS = ['notifications', 'stats', 'layout'];

function errorMessage(error: unknown, fallback: string): string {
    const message = (error as { response?: { data?: { message?: string } } }).response?.data?.message;
    return message ?? fallback;
}

export function useNotificationActions() {
    const toast = useToast();
    const { confirm } = useConfirm();
    const busy = ref(false);

    async function run(action: () => Promise<{ message: string }>, fallbackError: string): Promise<void> {
        busy.value = true;
        try {
            const result = await action();
            toast.success(result.message);
            router.reload({ only: RELOAD_PROPS });
        } catch (error) {
            toast.error(errorMessage(error, fallbackError));
        } finally {
            busy.value = false;
        }
    }

    function markAsRead(id: number): Promise<void> {
        return run(() => notificationApi.markAsRead(id), 'Gagal menandai notifikasi');
    }

    async function markAllAsRead(): Promise<void> {
        if (await confirm({ text: 'Tandai semua notifikasi sebagai dibaca?' })) {
            await run(() => notificationApi.markAllAsRead(), 'Gagal menandai semua notifikasi');
        }
    }

    async function remove(id: number): Promise<void> {
        if (await confirm({ text: 'Hapus notifikasi ini?', confirmText: 'Hapus', variant: 'danger' })) {
            await run(() => notificationApi.remove(id), 'Gagal menghapus notifikasi');
        }
    }

    function refresh(): void {
        router.reload({ only: RELOAD_PROPS });
    }

    return { busy, markAsRead, markAllAsRead, remove, refresh };
}
