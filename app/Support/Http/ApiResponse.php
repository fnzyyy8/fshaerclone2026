<?php

namespace App\Support\Http;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** One JSON shape for every API answer: { success, message, data, meta? } or { success, message, errors? }. */
final class ApiResponse
{
    public static function success(mixed $data = null, ?string $message = null, int $status = 200, array $meta = []): JsonResponse
    {
        $body = [
            'success' => true,
            'message' => $message,
            'data' => $data instanceof JsonResource ? $data->resolve() : $data,
        ];

        return response()->json($meta === [] ? $body : $body + ['meta' => $meta], $status);
    }

    public static function created(mixed $data = null, ?string $message = null): JsonResponse
    {
        return self::success($data, $message, 201);
    }

    /** @param  class-string<JsonResource>  $resource */
    public static function paginated(LengthAwarePaginator $paginator, string $resource, ?string $message = null): JsonResponse
    {
        $page = Paginated::make($paginator, $resource);

        return self::success($page['data'], $message, 200, $page['meta']);
    }

    public static function error(string $message, int $status = 400, array $errors = [], array $headers = []): JsonResponse
    {
        $body = ['success' => false, 'message' => $message];

        return response()->json($errors === [] ? $body : $body + ['errors' => $errors], $status, $headers);
    }

    /** Keeps messages written in the app (abort(403, '...')); framework texts become a friendly default. */
    public static function fromHttpException(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();
        $message = $e->getMessage();
        $writtenInApp = $message !== '' && $status < 500 && $status !== 429
            && $e->getPrevious() === null && ! str_starts_with($message, 'The route ');

        $default = match ($status) {
            401 => 'Sesi berakhir, silakan login kembali.',
            403 => 'Anda tidak memiliki akses.',
            404 => 'Data tidak ditemukan.',
            419 => 'Sesi halaman berakhir, muat ulang halaman.',
            429 => 'Terlalu banyak percobaan. Coba lagi nanti.',
            default => $status >= 500 ? 'Terjadi kesalahan pada server.' : 'Permintaan tidak dapat diproses.',
        };

        return self::error($writtenInApp ? $message : $default, $status, [], $e->getHeaders());
    }
}
