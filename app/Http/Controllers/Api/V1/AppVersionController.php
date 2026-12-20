<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppVersionController extends ApiController
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(): JsonResponse
    {
        return $this->ok(array_map(
            fn (?string $value) => $value ?: null,
            config('services.mobile_app')
        ));
    }
}
