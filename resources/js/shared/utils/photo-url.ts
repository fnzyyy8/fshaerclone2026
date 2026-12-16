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

/** thumbUrl: the server's small copy (thumb_url); the photo itself is used without one. */
export function photoUrls(url: string, thumbUrl?: string | null): PhotoUrls {
    const isPdf = isPdfUrl(url);

    return { thumb: (!isPdf && thumbUrl) || url, full: url, isPdf };
}
