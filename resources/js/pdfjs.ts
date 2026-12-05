// pdf.js, bundled from npm instead of cdnjs 3.11.174 (CVE-2024-4367).
// The legacy build keeps support for older mobile browsers used in the field.
import * as pdfjsLib from 'pdfjs-dist/legacy/build/pdf.mjs';
import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';

pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

// Views access it as the global `pdfjsLib`, the same name the old UMD script exposed.
window.pdfjsLib = pdfjsLib;
window.dispatchEvent(new Event('pdfjs:ready'));
