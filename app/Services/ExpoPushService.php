<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends push notifications to the mobile app through the Expo push service
 * (https://docs.expo.dev/push-notifications/sending-notifications/).
 */
class ExpoPushService extends BaseService
{
    /** Expo accepts at most 100 messages per request. */
    public const BATCH_SIZE = 100;

    /**
     * Sends one notification to every token.
     *
     * @param  iterable<string>  $tokens
     * @param  array<string, mixed>  $message  Expo message fields except `to` (title, body, data, channelId, ...)
     * @return array<int, string> tokens Expo reported as DeviceNotRegistered (the app was removed or signed out)
     */
    public function send(iterable $tokens, array $message): array
    {
        $invalid = [];

        foreach (collect($tokens)->chunk(self::BATCH_SIZE) as $chunk) {
            $chunk = $chunk->values();
            $tickets = $this->post($chunk->map(fn (string $token) => ['to' => $token] + $message)->all());

            foreach ($tickets as $i => $ticket) {
                if (($ticket['status'] ?? null) === 'error' && ($ticket['details']['error'] ?? null) === 'DeviceNotRegistered') {
                    $invalid[] = $chunk[$i];
                }
            }
        }

        return $invalid;
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>> push tickets, in the order of the messages (empty when the request failed)
     */
    private function post(array $messages): array
    {
        $request = Http::acceptJson()
            ->timeout((int) config('services.expo.timeout', 15))
            // Expo asks to retry rate limits (429) and server errors (5xx); other failures will not pass on a retry.
            ->retry(3, 1000, fn (\Throwable $e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError())), throw: false);

        if ($accessToken = config('services.expo.access_token')) {
            $request = $request->withToken($accessToken);
        }

        try {
            $response = $request->post(config('services.expo.push_url'), $messages);
        } catch (ConnectionException $e) {
            Log::warning('Expo push request failed', ['error' => $e->getMessage(), 'messages' => count($messages)]);

            return [];
        }

        if ($response->failed()) {
            Log::warning('Expo push request failed', [
                'status' => $response->status(),
                'errors' => $response->json('errors'),
                'messages' => count($messages),
            ]);

            return [];
        }

        return $response->json('data') ?? [];
    }
}
