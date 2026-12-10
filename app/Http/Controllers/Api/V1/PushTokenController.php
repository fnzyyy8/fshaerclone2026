<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\PushToken\DestroyPushTokenRequest;
use App\Http\Requests\PushToken\StorePushTokenRequest;
use App\Http\Resources\PushToken\PushTokenResource;
use App\Services\PushTokenService;
use Illuminate\Http\JsonResponse;

/** Registers the phone for push notifications (broadcasts) and removes it again on logout. */
class PushTokenController extends ApiController
{
    public function __construct(private readonly PushTokenService $tokens) {}

    public function store(StorePushTokenRequest $request): JsonResponse
    {
        $token = $this->tokens->register(
            $request->user(),
            $request->validated('token'),
            $request->validated('platform'),
        );

        return $this->ok(new PushTokenResource($token), 'Notifikasi aktif di perangkat ini.');
    }

    public function destroy(DestroyPushTokenRequest $request): JsonResponse
    {
        $this->tokens->remove($request->user(), $request->validated('token'));

        return $this->noContent('Notifikasi dimatikan di perangkat ini.');
    }
}
