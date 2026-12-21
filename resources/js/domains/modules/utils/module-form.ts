import type { ConversionItem, ConversionValues, IsometricSource, MaterialField, MaterialValues, PhotoSlot } from '@/domains/modules/types/form';

// Helpers shared by the create and edit pages of an input module (SK, SR, Gas In).

/**
 * The list page with the page and filters the user came from (RecordIndex saves them
 * under `<module>_pagination_state` for 10 minutes).
 */
export function listBackUrl(moduleKey: string, indexUrl: string): string {
    try {
        const saved = JSON.parse(localStorage.getItem(`${moduleKey}_pagination_state`) ?? 'null') as { search?: string; timestamp?: number } | null;
        if (saved?.search && saved.timestamp && Date.now() - saved.timestamp < 600_000) return indexUrl + saved.search;
    } catch {
        // Ignore a broken saved state.
    }
    return indexUrl;
}

/** Input values for the materials: the given ones, '' where empty. */
export function materialValues(fields: MaterialField[], values: Record<string, string | number | null> = {}): MaterialValues {
    return Object.fromEntries(fields.map((m) => [m.field, values[m.field] ?? '']));
}

// Inputs of the SK conversion appliances: the saved counts, '' where empty.
export function conversionValues(items: ConversionItem[]): ConversionValues {
    return Object.fromEntries(items.map((item) => [item.kode, item.jumlah ?? '']));
}

// konversi sent to store / update: every item of the form, null when empty (the server clears it).
export function conversionPayload(items: ConversionItem[], values: ConversionValues): Record<string, number | null> {
    return Object.fromEntries(items.map((item) => {
        const value = values[item.kode];
        return [item.kode, value === '' || value === undefined || value === null ? null : Number(value)];
    }));
}

/** Same rule as the Blade pages: required fields filled (and above 0 where `positive`). */
export function isMaterialComplete(fields: MaterialField[], values: MaterialValues): boolean {
    return fields.every((m) => {
        if (!m.required) return true;
        const value = values[m.field];
        if (value === '' || value === null || value === undefined) return false;
        return m.positive ? Number(value) > 0 : Number(value) >= 0;
    });
}

/** Copies the drawing's BOM into the materials the form has (others are ignored). */
export function applyBom(fields: MaterialField[], values: MaterialValues, totals: Record<string, number>): void {
    for (const m of fields) {
        if (m.field in totals) values[m.field] = totals[m.field]!;
    }
}

/** Validation errors of a JSON reply ({ errors: { field: [messages] } }) as lines. */
export function errorLines(errors: unknown): string[] {
    if (!errors || typeof errors !== 'object') return [];
    return Object.values(errors as Record<string, string[] | string>).flat();
}

/** The photo slot that holds an uploaded isometric (image or scan). */
export const ISOMETRIC_SLOT = 'isometrik_scan';

/**
 * Documentation photos offer both: the camera (watermarked) or an uploaded image. Only the
 * isometric "gambar" source is camera only (plain photo); its "scan" source takes a PDF.
 */
export const isCameraOnlySlot = (slot: { field: string; plainCamera?: boolean }): boolean => !!slot.plainCamera;

/** Only a super admin may remove a photo, picked or saved (same as the API). */
export const canRemovePhotos = (roles: string[] | undefined): boolean => !!roles?.includes('super_admin');

/**
 * A photo slot as the chosen isometric source wants it: "gambar" takes a plain camera photo,
 * "scan" a PDF document only,
 * "aplikasi" makes the isometric slot optional (the drawing is made in the editor).
 */
export function slotForSource<T extends PhotoSlot>(slot: T, source: IsometricSource | null): T {
    if (slot.field !== ISOMETRIC_SLOT || !source) return slot;
    if (source === 'gambar') return { ...slot, label: 'Ambil Gambar Isometrik', accept: ['image/*'], plainCamera: true };
    if (source === 'scan') return { ...slot, label: 'Upload PDF Isometrik', accept: ['application/pdf'] };
    return { ...slot, label: `${slot.label} (opsional)` };
}
