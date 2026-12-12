import { api } from '@/shared/utils/api';

// JSON endpoints that save an input module record (Sk/Sr/GasInDataController:
// store, update, photos/draft). The mobile app uses the same ones.

type SaveResult = { data?: { id: number }; errors?: Record<string, string[]> };

export function storeRecord(url: string, payload: Record<string, unknown>) {
    return api<SaveResult>({ method: 'post', url, data: payload });
}

export function updateRecord(url: string, payload: Record<string, unknown>) {
    return api<SaveResult>({ method: 'put', url, data: payload });
}

/** Uploads one photo slot as a draft (reviewed by the tracer later). 2 minute timeout. */
export function uploadDraftPhoto(recordUrl: string, slot: string, file: File) {
    const data = new FormData();
    data.append('slot_type', slot);
    data.append('file', file);
    return api<{ photo_id?: number; errors?: Record<string, string[]> }>(
        { method: 'post', url: `${recordUrl}/photos/draft`, data, timeout: 120_000 },
        'Upload gagal.',
    );
}

/** customers.validate-reff: the customer of a reff id, or a 404 reply. */
export function findCustomer<T>(urlTemplate: string, reffId: string) {
    return api<{ data?: T }>({ method: 'get', url: urlTemplate.replace('__REFF__', encodeURIComponent(reffId)) }, 'Gagal memeriksa Reference ID.');
}
