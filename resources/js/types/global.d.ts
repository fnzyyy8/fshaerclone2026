import type { Alpine } from 'alpinejs';
import type { AxiosStatic } from 'axios';

// public/js/geo-camera.js (plain script, not bundled); see composables/useGeoCamera.ts.
interface GeoCameraModule {
    configure(options: { workerName?: string }): void;
    capture(options: { title?: string; fileBase?: string }): Promise<File | null>;
    isPhotoSlot(label: string): boolean;
}

// Globals that the Blade views read from `window`. Each is set by one entry:
// Alpine + axios in app.ts / bootstrap.ts, pdfjsLib in pdfjs.ts,
// GeoCamera by public/js/geo-camera.js.
declare global {
    interface Window {
        Alpine: Alpine;
        axios: AxiosStatic;
        pdfjsLib: typeof import('pdfjs-dist/legacy/build/pdf.mjs');
        GeoCamera?: GeoCameraModule;
    }
}

export {};
