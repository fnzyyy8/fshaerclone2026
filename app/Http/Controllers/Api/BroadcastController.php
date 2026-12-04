<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Services\BroadcastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Active broadcast popups for the mobile app.
 * Closing one (seen) and loading its image reuse Web\BroadcastController.
 */
class BroadcastController extends Controller
{
    public function __construct(private readonly BroadcastService $broadcasts) {}

    /** Broadcasts the user should see now, oldest first (same rules as the web popup). */
    public function index(Request $request): JsonResponse
    {
        $items = $this->broadcasts->pendingFor($request->user())
            ->map(fn (Broadcast $b) => [
                'id' => $b->id,
                'title' => $b->title,
                'message' => $b->message,
                'display_mode' => $b->display_mode,
                'expires_at' => $b->expires_at?->toIso8601String(),
                // Path relative to the API host: the app adds its own base URL,
                // so it works whatever APP_URL the server is configured with.
                'image_path' => $b->image_path
                    ? route('api.v1.broadcasts.image', $b, absolute: false)
                    : null,
            ])
            ->values();

        return response()->json(['data' => $items]);
    }
}
