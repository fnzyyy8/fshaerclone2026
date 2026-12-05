import { readonly, ref } from 'vue';

// Vue version of window.showToast in layouts/app.blade.php.
// State lives at module level, so every component shares one toast list;
// <ToastContainer> (mounted once in AppLayout) renders it.

export type ToastType = 'success' | 'error' | 'warning' | 'info';

export interface Toast {
    id: number;
    type: ToastType;
    message: string;
}

const DURATION_MS = 4000;

const toasts = ref<Toast[]>([]);
let nextId = 1;

function dismiss(id: number): void {
    toasts.value = toasts.value.filter((toast) => toast.id !== id);
}

function show(type: ToastType, message: string): void {
    const id = nextId++;
    toasts.value.push({ id, type, message });
    window.setTimeout(() => dismiss(id), DURATION_MS);
}

export function useToast() {
    return {
        toasts: readonly(toasts),
        dismiss,
        show,
        success: (message: string) => show('success', message),
        error: (message: string) => show('error', message),
        warning: (message: string) => show('warning', message),
        info: (message: string) => show('info', message),
    };
}
