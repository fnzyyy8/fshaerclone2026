// Stored photo URLs are often Google Drive "file/d/<id>" links, which cannot be
// used in <img>. Same conversion as components/existing-photo.blade.php.

export interface PhotoUrls {
    /** URL for an <img> thumbnail. */
    thumb: string;
    /** URL to open the full photo (or the Drive PDF preview). */
    full: string;
    isPdf: boolean;
}

const DRIVE_FILE = /drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/;

export function isPdfUrl(url: string): boolean {
    return (url.split('?')[0] ?? '').toLowerCase().endsWith('.pdf');
}

export function photoUrls(url: string): PhotoUrls {
    const isPdf = isPdfUrl(url);
    const id = DRIVE_FILE.exec(url)?.[1];

    if (!id) {
        return { thumb: url, full: url, isPdf };
    }

    if (isPdf) {
        return {
            thumb: `https://drive.google.com/thumbnail?id=${id}&sz=w400`,
            full: `https://drive.google.com/file/d/${id}/preview`,
            isPdf,
        };
    }

    const image = `https://lh3.googleusercontent.com/d/${id}`;
    return { thumb: image, full: image, isPdf };
}
