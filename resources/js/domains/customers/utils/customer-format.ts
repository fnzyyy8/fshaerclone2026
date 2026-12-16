import type { DocType, ModuleSummary } from '@/domains/customers/types/customer';

// Display helpers shared by the customers pages.

/** 6-digit numeric ids are shown with a "00" prefix, others upper-cased. */
export function formatReffId(reffId: string | null | undefined): string {
    if (!reffId) return '';
    const value = String(reffId).trim();
    return /^\d{6}$/.test(value) ? `00${value}` : value.toUpperCase();
}

const jenisLabels: Record<string, string> = {
    pengembangan: 'Pengembangan',
    penetrasi: 'Penetrasi',
    on_the_spot_penetrasi: 'On The Spot Penetrasi',
    on_the_spot_pengembangan: 'On The Spot Pengembangan',
};

export function jenisLabel(jenis: string | null | undefined): string {
    return jenisLabels[jenis ?? ''] ?? 'Pengembangan';
}

// Full class names so Tailwind can find them.
const statusClasses: Record<string, string> = {
    lanjut: 'bg-green-100 text-green-800',
    in_progress: 'bg-blue-100 text-blue-800',
    pending: 'bg-yellow-100 text-yellow-800',
    batal: 'bg-red-100 text-red-800',
};

export function customerStatusClass(status: string | null | undefined): string {
    return statusClasses[status ?? ''] ?? 'bg-gray-100 text-gray-800';
}

/** SK/SR/Gas In chip: Done, Draft, or - when the module has no data yet. */
export function moduleBadge(module: ModuleSummary | null): { label: string; class: string } {
    if (!module) return { label: '-', class: 'bg-gray-100 text-gray-500' };
    return module.module_status === 'completed'
        ? { label: 'Done', class: 'bg-green-100 text-green-800' }
        : { label: 'Draft', class: 'bg-yellow-100 text-yellow-800' };
}

export function formatDateId(value: string | null | undefined): string {
    return value ? new Date(value).toLocaleDateString('id-ID') : '-';
}

export const docTypeMeta: Record<DocType, { label: string; icon: string; previewPath: string }> = {
    gas_in: { label: 'BA Gas In', icon: 'fa-fire', previewPath: 'berita-acara' },
    mgrt: { label: 'BA MGRT', icon: 'fa-tachometer-alt', previewPath: 'ba-mgrt' },
    ba_sr: { label: 'BA SR', icon: 'fa-file-signature', previewPath: 'ba-sr' },
    ba_sk: { label: 'BA SK', icon: 'fa-file-contract', previewPath: 'ba-sk' },
    isometrik_sk: { label: 'Isometrik SK', icon: 'fa-drafting-compass', previewPath: 'isometrik-sk' },
    isometrik_sr: { label: 'Isometrik SR', icon: 'fa-project-diagram', previewPath: 'isometrik-sr' },
};

/** Link to create or edit a module form for a customer. */
export function moduleUrl(path: 'sk' | 'sr' | 'gas-in', module: ModuleSummary | null, reffId: string): string {
    return module ? `/${path}/${module.id}/edit` : `/${path}/create?reff_id=${encodeURIComponent(reffId)}`;
}
