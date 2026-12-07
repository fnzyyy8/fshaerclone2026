<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Resources\Broadcast\BroadcastPopupResource;
use App\Models\Broadcast;
use App\Services\BroadcastService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Broadcast popups for the mobile app: list, close (seen) and image. */
class BroadcastController extends ApiController
{
    public function __construct(private readonly BroadcastService $broadcasts) {}

    /** Broadcasts the user should see now, oldest first (same rules as the web popup). */
    public function index(Request $request): JsonResponse
    {
        return $this->ok(BroadcastPopupResource::collection($this->broadcasts->pendingFor($request->user())));
    }

    /** Called when the user closes the popup; recorded is false when it is not addressed to them. */
    public function seen(Request $request, Broadcast $broadcast): JsonResponse
    {
        return $this->ok(['recorded' => $this->broadcasts->markSeen($broadcast, $request->user())]);
    }

    /** Only addressed users (and super admins) can load the image. */
    public function image(Request $request, Broadcast $broadcast): Response
    {
        $path = $this->broadcasts->imagePathFor($broadcast, $request->user());
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400']);
    }
}
