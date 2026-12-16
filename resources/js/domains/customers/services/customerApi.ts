import type { CustomerFilters, SelectedCustomer } from '@/domains/customers/types/customer';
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

/** Download Advance: per document / photo key, how many of the chosen customers have it. */
export function fetchDownloadAvailability(ids: string[]) {
    return api<{ docs?: Record<string, number>; photos?: Record<string, number> }>(
        { method: 'post', url: '/customers/documents/availability', data: { ids } },
        'Gagal memeriksa ketersediaan dokumen',
    );
}

export function validateCustomerWithNotes(reffId: string, notes: string) {
    return api({ method: 'post', url: `/customers/${encodeURIComponent(reffId)}/validate`, data: { notes } }, 'Gagal memvalidasi calon pelanggan');
}

export function rejectCustomer(reffId: string, notes: string) {
    return api({ method: 'post', url: `/customers/${encodeURIComponent(reffId)}/reject`, data: { notes } }, 'Gagal menolak calon pelanggan');
}

/** Super admin: deletes every documentation photo of the customer's SK / SR / Gas In. */
export function cancelDocumentation(reffId: string, module: 'sk' | 'sr' | 'gas_in', reason: string) {
    return api(
        { method: 'post', url: `/customers/${encodeURIComponent(reffId)}/documentation/${module}/cancel`, data: { reason } },
        'Gagal membatalkan dokumentasi',
    );
}
