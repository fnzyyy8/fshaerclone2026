import { usePage } from '@inertiajs/vue3';
import { ref } from 'vue';

// Uses the existing framework-free module public/js/geo-camera.js (camera +
// GPS + watermark), the same one <x-geo-camera /> loads on Blade pages.
// The script is added to the page once, on the first capture.

const SCRIPT_SRC = '/js/geo-camera.js';

let loading: Promise<void> | null = null;

function loadScript(): Promise<void> {
    if (window.GeoCamera) {
        return Promise.resolve();
    }
    loading ??= new Promise<void>((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT_SRC;
        script.onload = () => resolve();
        script.onerror = () => {
            loading = null;
            reject(new Error('Modul kamera gagal dimuat.'));
        };
        document.head.appendChild(script);
    });
    return loading;
}

/** True for "Foto ..." slots and false for "Scan ..." slots (GeoCamera.isPhotoSlot). */
export function isCameraSlot(label: string): boolean {
    return /\bfoto\b/i.test(label) && !/\bscan\b/i.test(label);
}

export function useGeoCamera() {
    const page = usePage();
    const busy = ref(false);

    /** Opens the camera; resolves with a JPEG (watermarked unless stamp is false), or null if cancelled. */
    async function capture(title: string, fileBase: string, stamp = true): Promise<File | null> {
        if (busy.value) {
            return null;
        }
        busy.value = true;
        try {
            await loadScript();
            const user = page.props.auth.user;
            window.GeoCamera?.configure({ workerName: user?.full_name || user?.name || '' });
            return (await window.GeoCamera?.capture({ title, fileBase, stamp })) ?? null;
        } finally {
            busy.value = false;
        }
    }

    return { busy, capture };
}
