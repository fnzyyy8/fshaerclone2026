<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\ClientError\StoreClientErrorRequest;
use App\Services\ClientErrorService;
use Illuminate\Http\JsonResponse;

/**
 * Error reports from the mobile app. Open without login, because the errors worth seeing
 * often happen before sign-in completes; a valid token, when sent, adds the user to the log.
 */
class ClientErrorController extends ApiController
{
    public function __construct(private readonly ClientErrorService $errors) {}

    public function store(StoreClientErrorRequest $request): JsonResponse
    {
        $this->errors->record($request->validated(), $request->user('sanctum'), $request->ip());

        return $this->created(null, 'Laporan error tercatat.');
    }
}
