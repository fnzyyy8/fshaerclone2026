import type { BaSignatureStatus, BaSignerRole } from '@/shared/types/ba-signature';
import { api } from '@/shared/utils/api';

// JSON endpoints of BaSignatureController (routes signatures.*).

type StatusResult = { data?: BaSignatureStatus | null; pending_count?: number };

function signatureUrl(reffId: string, baType: string): string {
    return `/signatures/${encodeURIComponent(reffId)}/${encodeURIComponent(baType)}`;
}

export function fetchSignatureStatus(reffId: string, baType: string) {
    return api<StatusResult>({ method: 'get', url: signatureUrl(reffId, baType) });
}

export function saveSignature(reffId: string, baType: string, payload: { signature: string; signer_name: string; signer_role: BaSignerRole }) {
    return api<StatusResult>({ method: 'post', url: signatureUrl(reffId, baType), data: payload }, 'Terjadi kesalahan jaringan saat menyimpan tanda tangan.');
}

export function removeSignature(reffId: string, baType: string, signerRole: BaSignerRole) {
    return api<StatusResult>({ method: 'delete', url: signatureUrl(reffId, baType), data: { signer_role: signerRole } }, 'Gagal membatalkan tanda tangan.');
}

export function defaultPreviewUrl(reffId: string, baType: string): string {
    return `${signatureUrl(reffId, baType)}/preview`;
}
