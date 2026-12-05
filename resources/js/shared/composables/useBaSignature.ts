import { router } from '@inertiajs/vue3';
import { readonly, ref } from 'vue';
import { useToast } from '@/shared/composables/useToast';
import { fetchSignatureStatus } from '@/shared/services/baSignatureApi';
import type { BaSignatureRequest, BaSignatureStatus } from '@/shared/types/ba-signature';

// Vue version of window.openBaSignatureModal / window.requireBaSignatureAndRun
// (components/ba-signature-modal.blade.php). State lives at module level, so
// every page shares one modal; <BaSignatureModal> (mounted once in AppLayout)
// renders it. Cards listen with onSignatureUpdated() to refresh their item.

type UpdateListener = (reffId: string, baType: string, data: BaSignatureStatus | null) => void;

/** BA types that also need the officer's signature: signing them changes the task count. */
const OFFICER_TYPES = ['ba_sk', 'ba_sr', 'ba_mgrt'];

const current = ref<BaSignatureRequest | null>(null);
const listeners = new Set<UpdateListener>();

function open(request: BaSignatureRequest): void {
    current.value = request;
}

function close(): void {
    current.value = null;
}

function notifyUpdated(reffId: string, baType: string, data: BaSignatureStatus | null): void {
    listeners.forEach((listener) => listener(reffId, baType, data));
    if (OFFICER_TYPES.includes(baType)) {
        router.reload({ only: ['layout'] });
    }
}

/** Subscribe to saved/removed signatures; returns the unsubscribe function. */
function onSignatureUpdated(listener: UpdateListener): () => void {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

/**
 * Run `action` once the BA is signed by the customer. When it is not signed yet,
 * open the preview + signature modal first and run `action` after saving.
 */
async function requireSignatureAndRun(request: Omit<BaSignatureRequest, 'onSigned'>, action: () => void): Promise<void> {
    const toast = useToast();
    const result = await fetchSignatureStatus(request.reffId, request.baType);
    const status = result.success ? result.data : null;

    if (status?.signed) {
        action();
        return;
    }
    if (status && !status.can_preview_and_sign) {
        toast.warning(status.blocked_reason || 'Belum masuk ke prosesnya atau detail material belum diisi.');
        return;
    }

    toast.warning(`Silakan preview dan tandatangani ${request.baLabel || request.baType} terlebih dahulu.`);
    open({ ...request, onSigned: () => action() });
}

export function useBaSignature() {
    return { current: readonly(current), open, close, notifyUpdated, onSignatureUpdated, requireSignatureAndRun };
}
