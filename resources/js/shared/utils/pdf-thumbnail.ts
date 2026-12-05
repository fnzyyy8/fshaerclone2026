import { loadPdfjs } from '@/shared/utils/pdfjs-loader';

// Renders page 1 of a PDF to a PNG data URL, for upload previews.
// pdf.js is imported on demand so pages without PDF uploads never load it.

/** Resolves with a data URL, or null when the PDF cannot be rendered. */
export async function renderPdfThumbnail(file: Blob, scale = 1.5): Promise<string | null> {
    try {
        const pdfjs = await loadPdfjs();
        const data = new Uint8Array(await file.arrayBuffer());
        // The Blade pages still pass `isEvalSupported: false`; pdf.js 6 no longer has
        // that option (not in DocumentInitParameters), so it is left out here.
        const task = pdfjs.getDocument({ data });
        const pdf = await task.promise;
        const page = await pdf.getPage(1);
        const viewport = page.getViewport({ scale });

        const canvas = document.createElement('canvas');
        canvas.width = viewport.width;
        canvas.height = viewport.height;
        await page.render({ canvas, viewport }).promise;

        const url = canvas.toDataURL('image/png');
        await task.destroy();
        return url;
    } catch (error) {
        console.warn('PDF thumbnail generation failed:', error);
        return null;
    }
}
