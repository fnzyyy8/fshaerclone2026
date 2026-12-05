import { readonly, ref } from 'vue';

// Vue version of window.showConfirm in layouts/app.blade.php, replacing the
// browser's confirm(). Usage:
//   const { confirm } = useConfirm();
//   if (await confirm({ text: 'Hapus data ini?', variant: 'danger' })) { ... }
// <ConfirmDialog> (mounted once in AppLayout) renders the open request.

export interface ConfirmOptions {
    title?: string;
    text?: string;
    confirmText?: string;
    cancelText?: string;
    variant?: 'primary' | 'danger';
}

interface ConfirmRequest extends Required<ConfirmOptions> {
    resolve: (answer: boolean) => void;
}

const current = ref<ConfirmRequest | null>(null);

function confirm(options: ConfirmOptions = {}): Promise<boolean> {
    // A second request while one is open answers the first with "no".
    current.value?.resolve(false);

    return new Promise((resolve) => {
        current.value = {
            title: options.title ?? 'Konfirmasi',
            text: options.text ?? 'Apakah Anda yakin?',
            confirmText: options.confirmText ?? 'Ya',
            cancelText: options.cancelText ?? 'Batal',
            variant: options.variant ?? 'primary',
            resolve,
        };
    });
}

function answer(value: boolean): void {
    current.value?.resolve(value);
    current.value = null;
}

export function useConfirm() {
    return {
        current: readonly(current),
        confirm,
        answer,
    };
}
