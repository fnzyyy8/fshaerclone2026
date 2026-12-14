// Rough box around Indonesia (south-west, north-east corners as [lat, lng]).
export const INDONESIA_BOUNDS: [[number, number], [number, number]] = [
    [-11.5, 94.5],
    [6.5, 141.5],
];

/** False for coordinates that cannot be in Indonesia, e.g. swapped lat/lng or a test GPS fix. */
export function isInIndonesia(lat: number, lng: number): boolean {
    const [[south, west], [north, east]] = INDONESIA_BOUNDS;
    return lat >= south && lat <= north && lng >= west && lng <= east;
}
