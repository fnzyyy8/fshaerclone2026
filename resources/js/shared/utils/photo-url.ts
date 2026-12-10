// URLs to show a stored photo or PDF. Same rules as components/existing-photo.blade.php.

export interface PhotoUrls {
    /** URL for an <img> thumbnail. */
    thumb: string;
    /** URL to open the full photo or PDF. */
    full: string;
    isPdf: boolean;
}

export function isPdfUrl(url: string): boolean {
    return (url.split('?')[0] ?? '').toLowerCase().endsWith('.pdf');
}

export function photoUrls(url: string): PhotoUrls {
    return { thumb: url, full: url, isPdf: isPdfUrl(url) };
}
