import type { CustomerFilters, SelectedCustomer, SyncPreview } from '@/domains/customers/types/customer';
import { api } from '@/shared/utils/api';

// JSON endpoints behind the customers pages.

export function validateCustomer(reffId: string) {
    return api({ method: 'post', url: `/customers/${encodeURIComponent(reffId)}/validate`, data: {} }, 'Gagal memvalidasi pelanggan');
}

export function deleteCustomer(reffId: string) {
    return api({ method: 'delete', url: `/customers/${encodeURIComponent(reffId)}` }, 'Gagal menghapus calon pelanggan.');
}

/** Every customer matching the list filters, for "Pilih Semua Halaman". */
export function fetchAllCustomerIds(filters: Partial<CustomerFilters>) {
    return api<{ customers?: SelectedCustomer[] }>(
        { url: '/customers/get-all-ids', params: { search: filters.search, status: filters.status, progress: filters.progress_status } },
        'Gagal memilih semua customer',
    );
}

export async function fetchSyncPreview(): Promise<SyncPreview & { error?: string }> {
    const result = await api<SyncPreview & { error?: string }>({ url: '/customers/sync-preview' }, 'Gagal memuat data sync');
    // This endpoint answers without a `success` flag; an `error` key means failure.
    return result;
}

export function validateCustomerWithNotes(reffId: string, notes: string) {
    return api({ method: 'post', url: `/customers/${encodeURIComponent(reffId)}/validate`, data: { notes } }, 'Gagal memvalidasi calon pelanggan');
}

export function rejectCustomer(reffId: string, notes: string) {
    return api({ method: 'post', url: `/customers/${encodeURIComponent(reffId)}/reject`, data: { notes } }, 'Gagal menolak calon pelanggan');
}
