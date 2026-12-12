import type { MaterialField, MaterialValues } from '@/domains/modules/types/form';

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
