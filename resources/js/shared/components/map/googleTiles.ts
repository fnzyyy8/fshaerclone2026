import L from 'leaflet';
import { api } from '@/shared/utils/api';

// Google Map Tiles API (2D roadmap) for StreetMap, through GoogleMapTilesController.
// Off unless the server has GOOGLE_MAPS_API_KEY: then `googleRoadmap()` resolves null and
// the map keeps OpenStreetMap. Google requires its attribution on the map: "Google Maps"
// plus the copyright text for the area in view (viewport endpoint).
// Docs: https://developers.google.com/maps/documentation/tile/2d-tiles-overview

interface GoogleSession {
    key: string;
    session: string;
}

let sessionRequest: Promise<GoogleSession | null> | null = null;

/** One request per page load, shared by every map on the page. */
function loadSession(): Promise<GoogleSession | null> {
    sessionRequest ??= api<GoogleSession>({ url: '/maps/google/session' }).then((result) =>
        result.success ? { key: result.key, session: result.session } : null,
    );
    return sessionRequest;
}

/** Google roadmap tile layer that keeps its attribution in step with the view; null when Google is off. */
export async function googleRoadmap(): Promise<L.TileLayer | null> {
    const google = await loadSession();
    if (!google) {
        return null;
    }

    const layer = L.tileLayer(
        `https://tile.googleapis.com/v1/2dtiles/{z}/{x}/{y}?session=${encodeURIComponent(google.session)}&key=${encodeURIComponent(google.key)}`,
        { maxZoom: 20, attribution: 'Google Maps' },
    );

    let map: L.Map | null = null; // the map the layer is on
    let timer: ReturnType<typeof setTimeout> | undefined;
    let shown = 'Google Maps';

    const setAttribution = (text: string): void => {
        map?.attributionControl?.removeAttribution(shown);
        shown = text;
        map?.attributionControl?.addAttribution(shown);
    };

    const refresh = (): void => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            if (!map) {
                return;
            }
            const bounds = map.getBounds();
            const result = await api<{ copyright: string }>({
                url: '/maps/google/viewport',
                params: {
                    zoom: map.getZoom(),
                    north: Math.min(89.9, bounds.getNorth()),
                    south: Math.max(-89.9, bounds.getSouth()),
                    east: L.Util.wrapNum(bounds.getEast(), [-180, 180], true),
                    west: L.Util.wrapNum(bounds.getWest(), [-180, 180], true),
                },
            });
            if (map && result.success && result.copyright) {
                setAttribution(`Google Maps · ${result.copyright}`);
            }
        }, 500);
    };

    // Leaflet sets the layer's map just before 'add' and clears it just after 'remove'.
    layer.on('add', () => {
        map = (layer as unknown as { _map: L.Map })._map;
        map.on('moveend', refresh);
        refresh();
    });
    layer.on('remove', () => {
        clearTimeout(timer);
        map?.off('moveend', refresh);
        map?.attributionControl?.removeAttribution(shown);
        shown = 'Google Maps';
        map = null;
    });

    return layer;
}
