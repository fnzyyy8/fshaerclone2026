<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Models\CalonPelanggan;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Any account working on the customer saves its position from the phone's GPS (also later from
 * the offline queue); admin and super admin are notified. Only the coordinates change; the rest of
 * the customer stays with admin / tracer (PUT /customers/{reff}).
 */
class CustomerLocationController extends ApiController
{
    public function update(Request $request, NotificationService $notifications, string $reffId): JsonResponse
    {
        // The project scope hides customers of other projects: 404.
        $customer = CalonPelanggan::findOrFail($reffId);
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $before = $customer->hasCoordinates()
            ? ['lat' => (float) $customer->latitude, 'lng' => (float) $customer->longitude]
            : null;
        $customer->setCoordinates((float) $data['latitude'], (float) $data['longitude'], 'gps');

        try {
            $notifications->notifyCustomerLocationUpdated(
                $customer,
                $request->user(),
                $before ? $this->meters($before['lat'], $before['lng'], (float) $data['latitude'], (float) $data['longitude']) : null,
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->ok([
            'latitude' => (float) $customer->latitude,
            'longitude' => (float) $customer->longitude,
            'coordinate_source' => $customer->coordinate_source,
            'coordinate_updated_at' => $customer->coordinate_updated_at?->toIso8601String(),
        ], 'Lokasi pelanggan diperbarui.');
    }

    /** Great-circle distance in metres (haversine). */
    private function meters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * 6371000 * asin(sqrt($h));
    }
}
