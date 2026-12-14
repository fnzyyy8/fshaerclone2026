// Display formatters shared by Vue pages. Output matches the Blade pages
// (id-ID locale, dd/mm/yyyy), so migrated pages look the same.

type DateInput = string | number | Date | null | undefined;

function toDate(value: DateInput): Date | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }
    const date = value instanceof Date ? value : new Date(value);
    return Number.isNaN(date.getTime()) ? null : date;
}

/** 05/12/2026, or "-" when empty or invalid. */
export function formatDate(value: DateInput): string {
    const date = toDate(value);
    if (!date) {
        return '-';
    }
    return date.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

/** 05/12/2026 14.30, or "-" when empty or invalid. */
export function formatDateTime(value: DateInput): string {
    const date = toDate(value);
    if (!date) {
        return '-';
    }
    return date.toLocaleString('id-ID', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** 1536 → "1.5 KB". */
export function formatFileSize(bytes: number | null | undefined): string {
    if (!bytes || bytes <= 0) {
        return '0 Bytes';
    }
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.min(Math.floor(Math.log(bytes) / Math.log(k)), sizes.length - 1);
    return `${parseFloat((bytes / k ** i).toFixed(2))} ${sizes[i]}`;
}

/** -7.801234, 110.364567 → "-7.801234, 110.364567" (6 decimals ≈ 10 cm). */
export function formatCoordinate(lat: number, lng: number): string {
    return `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
}
