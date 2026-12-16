import type { Alpine } from 'alpinejs';
import type { AxiosStatic } from 'axios';

// public/js/geo-camera.js (plain script, not bundled); see composables/useGeoCamera.ts.
interface GeoCameraModule {
    configure(options: { workerName?: string }): void;
    /** stamp: false takes a plain photo (no watermark, no GPS wait). */
    capture(options: { title?: string; fileBase?: string; stamp?: boolean }): Promise<File | null>;
    isPhotoSlot(label: string): boolean;
}

// public/js/isometric-symbols.js (plain script, not bundled): isometric symbols of the
// SK / SR isometric editor; see domains/modules/composables/useIsometricEditor.ts.
type IsoVec2 = [number, number];
interface IsoPlane {
    u: IsoVec2;
    v: IsoVec2;
}
interface IsoSymbolDef {
    key: string;
    kind: 'inline' | 'end' | 'start' | 'corner' | 'consumable' | string;
    mode?: string;
}
interface IsoSymbolsModule {
    plane(world: number[], mode?: string): IsoPlane;
    forField(field: string): IsoSymbolDef | null | undefined;
    body(key: string, x: number, y: number, plane: IsoPlane): string;
    corner(key: string, nodeX: number, nodeY: number, legs: { world: number[]; pipeField: string }[], inset?: number): string;
    icon(fieldOrKey: string, size?: number): string;
    socketBody(x: number, y: number, plane: IsoPlane): string;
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
        IsoSymbols?: IsoSymbolsModule;
    }
}

export {};
