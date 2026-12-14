<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Map Tiles API (2D roadmap tiles) for the shared StreetMap component.
 * Off unless GOOGLE_MAPS_API_KEY is set; the map then uses OpenStreetMap.
 *
 * The browser loads the tiles itself, so it gets the key: restrict the key in Google
 * Cloud Console to the Map Tiles API and to this app's HTTP referrers.
 * Docs: https://developers.google.com/maps/documentation/tile/2d-tiles-overview
 */
class GoogleMapTilesController extends Controller
{
    private const BASE_URL = 'https://tile.googleapis.com';

    private const SESSION_CACHE_KEY = 'google_map_tiles:session';

    /** Key and session token for the tile URL. 404 when Google tiles are off. */
    public function session(): JsonResponse
    {
        $key = config('services.google_maps.key');
        if (! $key) {
            return response()->json(['success' => false, 'message' => 'Google Maps tidak aktif.'], 404);
        }

        $session = Cache::get(self::SESSION_CACHE_KEY);
        if (! $session) {
            // A token lasts two weeks; one is shared by every user until shortly before it expires.
            $response = Http::timeout(10)->post(self::BASE_URL."/v1/createSession?key={$key}", [
                'mapType' => 'roadmap',
                'language' => 'id-ID',
                'region' => 'ID',
            ]);

            if ($response->failed() || ! $response->json('session')) {
                Log::warning('Google Map Tiles createSession failed', ['status' => $response->status()]);

                return response()->json(['success' => false, 'message' => 'Sesi Google Maps gagal dibuat.'], 503);
            }

            $session = $response->json('session');
            $ttl = max(60, (int) $response->json('expiry') - time() - 3600);
            Cache::put(self::SESSION_CACHE_KEY, $session, $ttl);
        }

        return response()->json(['success' => true, 'key' => $key, 'session' => $session]);
    }

    /** Copyright text Google requires on the map for the area in view. */
    public function viewport(Request $request): JsonResponse
    {
        $key = config('services.google_maps.key');
        $session = Cache::get(self::SESSION_CACHE_KEY);
        if (! $key || ! $session) {
            return response()->json(['success' => false, 'message' => 'Google Maps tidak aktif.'], 404);
        }

        $bounds = $request->validate([
            'zoom' => 'required|integer|between:0,22',
            'north' => 'required|numeric|between:-90,90',
            'south' => 'required|numeric|between:-90,90',
            'east' => 'required|numeric|between:-180,180',
            'west' => 'required|numeric|between:-180,180',
        ]);

        $response = Http::timeout(10)->get(self::BASE_URL.'/tile/v1/viewport', [
            ...$bounds,
            'session' => $session,
            'key' => $key,
        ]);

        if ($response->failed()) {
            return response()->json(['success' => false, 'message' => 'Atribusi Google Maps gagal dimuat.'], 503);
        }

        return response()->json(['success' => true, 'copyright' => (string) $response->json('copyright', '')]);
    }
}
