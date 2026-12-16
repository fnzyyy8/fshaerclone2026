// URL that opens a PDF of this app in a new tab through /pdf-view (PdfViewController), so
// the tab shows the JARS icon and a readable title instead of Chrome's cached favicon.
// Links to another site (or blob: URLs) are returned unchanged.
export function pdfTabUrl(url: string, title?: string): string {
    let path: string;
    try {
        const parsed = new URL(url, window.location.origin);
        if (parsed.origin !== window.location.origin || !['http:', 'https:'].includes(parsed.protocol)) return url;
        path = `${parsed.pathname}${parsed.search}`;
    } catch {
        return url;
    }
    const query = new URLSearchParams({ src: path });
    if (title) query.set('title', title);
    return `/pdf-view?${query.toString()}`;
}
