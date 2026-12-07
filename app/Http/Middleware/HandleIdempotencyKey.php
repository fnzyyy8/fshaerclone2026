<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deduplicates retried mobile POST requests carrying an Idempotency-Key header.
 * Replays the cached 2xx JSON response when the same user retries an identical payload.
 */
class HandleIdempotencyKey
{
    public function handle(Request $request, Closure $next): Response
    {
        // Only apply to genuine POST requests (skip _method=PUT/DELETE spoofing).
        if (! $request->isMethod('POST') || $request->getRealMethod() !== 'POST') {
            return $next($request);
        }

        $rawKey = trim((string) $request->header('Idempotency-Key', ''));
        if ($rawKey === '' || strlen($rawKey) > 128) {
            return $next($request);
        }

        $userId = (string) ($request->user()?->getAuthIdentifier() ?? 'guest');
        $cacheKey = 'api:idempotency:'.hash('sha256', "{$userId}|{$request->path()}|{$rawKey}");
        $payloadHash = $this->fingerprint($request);

        $lock = Cache::lock("{$cacheKey}:lock", 15);

        return $lock->block(5, function () use ($request, $next, $cacheKey, $payloadHash): Response {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                if (($cached['payload_hash'] ?? null) !== $payloadHash) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Idempotency-Key sudah digunakan untuk permintaan yang berbeda.',
                    ], 409);
                }

                return response()
                    ->json($cached['body'] ?? null, (int) ($cached['status'] ?? 200))
                    ->header('X-Idempotent-Replay', 'true');
            }

            $response = $next($request);

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                $content = $response->getContent();
                $decoded = is_string($content) ? json_decode($content, true) : null;
                if (is_array($decoded)) {
                    Cache::put($cacheKey, [
                        'status' => $status,
                        'body' => $decoded,
                        'payload_hash' => $payloadHash,
                    ], now()->addHours(24));
                }
            }

            return $response;
        });
    }

    private function fingerprint(Request $request): string
    {
        $normalized = $this->normalizeValue($request->except(['_method']));

        return hash('sha256', (string) json_encode($normalized));
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return [
                'file' => $value->getClientOriginalName(),
                'size' => $value->getSize(),
            ];
        }

        if (is_array($value)) {
            $out = [];
            $keys = array_keys($value);
            sort($keys);
            foreach ($keys as $k) {
                $out[$k] = $this->normalizeValue($value[$k]);
            }

            return $out;
        }

        return $value;
    }
}
