<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Http\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/** Base for API controllers: every answer goes through ApiResponse, so the JSON shape is always the same. */
abstract class ApiController extends Controller
{
    protected function ok(mixed $data = null, ?string $message = null): JsonResponse
    {
        return ApiResponse::success($data, $message);
    }

    protected function created(mixed $data = null, ?string $message = null): JsonResponse
    {
        return ApiResponse::created($data, $message);
    }

    /** @param  class-string<JsonResource>  $resource */
    protected function paginated(LengthAwarePaginator $page, string $resource, ?string $message = null): JsonResponse
    {
        return ApiResponse::paginated($page, $resource, $message);
    }

    protected function noContent(?string $message = null): JsonResponse
    {
        return ApiResponse::success(null, $message);
    }
}
