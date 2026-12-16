<?php

namespace App\Services;

use App\Models\DriveConnection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Stakeholder Google Drive connections through an Apps Script Web App
 * (resources/apps-script/drive-connector.gs) deployed in the stakeholder's own account:
 * no Google Cloud Console, one token per connection.
 *
 * Every request is JSON {action, ts, payload (JSON string), sig}, sig = HMAC-SHA256 of
 * "ts.action.payload" with the connection's token. A test ("ping") must come back from the
 * approved Google account before the connection is active.
 */
class DriveConnectionService
{
    /** A Web App URL of Apps Script: https://script.google.com/macros/s/<id>/exec */
    public const URL_PATTERN = '#^https://script\.google\.com/(a/macros/[^/]+|macros)/s/[A-Za-z0-9_-]+/exec$#';

    public function create(array $data, User $user): DriveConnection
    {
        return DB::transaction(function () use ($data, $user) {
            $connection = DriveConnection::create([
                'name' => $data['name'],
                'approved_email' => mb_strtolower($data['approved_email']),
                'contents' => array_values($data['contents']),
                'token' => $this->newToken(),
                'status' => DriveConnection::STATUS_PENDING,
                'created_by' => $user->id,
            ]);
            $connection->projects()->sync($data['project_ids']);

            return $connection;
        });
    }

    public function update(DriveConnection $connection, array $data): void
    {
        DB::transaction(function () use ($connection, $data) {
            $email = mb_strtolower($data['approved_email']);
            $connection->fill([
                'name' => $data['name'],
                'approved_email' => $email,
                'contents' => array_values($data['contents']),
            ]);
            // Another account approved: the connection must be tested again.
            if ($connection->isDirty('approved_email') && $connection->status === DriveConnection::STATUS_ACTIVE) {
                $connection->status = DriveConnection::STATUS_PENDING;
            }
            $connection->save();
            $connection->projects()->sync($data['project_ids']);
        });
    }

    /** Saves the Web App URL and tests it. */
    public function connect(DriveConnection $connection, string $url): DriveConnection
    {
        $connection->webapp_url = trim($url);
        $connection->save();

        return $this->test($connection);
    }

    /**
     * Pings the Web App: active when it answers with this token and runs as the approved
     * account, otherwise error with the reason. A disconnected connection stays disconnected.
     */
    public function test(DriveConnection $connection, bool $activate = true): DriveConnection
    {
        $connection->last_checked_at = now();
        try {
            $answer = $this->send($connection, 'ping');
            $email = mb_strtolower((string) ($answer['email'] ?? ''));
            if ($email !== $connection->approved_email) {
                throw new \RuntimeException("Apps Script berjalan sebagai {$email}, bukan email yang disetujui ({$connection->approved_email}).");
            }
            $connection->fill([
                'connected_email' => $email,
                'folder_url' => $answer['folder_url'] ?? $connection->folder_url,
                'last_error' => null,
            ]);
            if ($activate || $connection->status !== DriveConnection::STATUS_DISCONNECTED) {
                $connection->status = DriveConnection::STATUS_ACTIVE;
                $connection->connected_at ??= now();
            }
        } catch (\Throwable $e) {
            $connection->last_error = $e->getMessage();
            if ($connection->status !== DriveConnection::STATUS_DISCONNECTED || $activate) {
                $connection->status = DriveConnection::STATUS_ERROR;
            }
        }
        $connection->save();

        return $connection;
    }

    public function disconnect(DriveConnection $connection): void
    {
        $connection->update(['status' => DriveConnection::STATUS_DISCONNECTED]);
    }

    /**
     * New token: the old one stops working at once. The stakeholder pastes the new script
     * code (or only the TOKEN line) and the connection is tested again.
     */
    public function regenerateToken(DriveConnection $connection): void
    {
        $connection->update([
            'token' => $this->newToken(),
            'status' => DriveConnection::STATUS_PENDING,
            'last_error' => null,
        ]);
    }

    /** The Apps Script file with this connection's token, account and folder filled in. */
    public function scriptCode(DriveConnection $connection): string
    {
        return strtr((string) file_get_contents(resource_path('apps-script/drive-connector.gs')), [
            '{{TOKEN}}' => $connection->token,
            '{{EMAIL}}' => $connection->approved_email,
            '{{NAME}}' => str_replace(["\n", '*/'], ' ', $connection->name),
            '{{FOLDER}}' => str_replace(["'", '\\', "\n"], '', $connection->folderName()),
        ]);
    }

    /**
     * One signed request to the Web App; the answer's JSON, or an exception with its error.
     *
     * @return array<string, mixed>
     */
    public function send(DriveConnection $connection, string $action, array $payload = []): array
    {
        if (! $connection->webapp_url) {
            throw new \RuntimeException('URL Web App belum diisi.');
        }
        $ts = (string) time();
        // ASCII only (non-ASCII as \uXXXX): Apps Script signs the text in its own charset, not UTF-8,
        // so a "¶" or "é" in the data made every signature differ ("Token tidak cocok").
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $sig = hash_hmac('sha256', "{$ts}.{$action}.{$body}", $connection->token);

        // Apps Script answers a POST with a redirect to the result, fetched with GET.
        $response = Http::timeout(90)->acceptJson()
            ->post($connection->webapp_url, ['action' => $action, 'ts' => $ts, 'payload' => $body, 'sig' => $sig]);

        $answer = $response->json();
        if (! is_array($answer)) {
            throw new \RuntimeException('Web App tidak menjawab JSON (HTTP '.$response->status().'). Pastikan akses "Anyone" dan URL berakhiran /exec.');
        }
        if (! ($answer['ok'] ?? false)) {
            throw new \RuntimeException((string) ($answer['error'] ?? 'Web App menolak request.'));
        }

        return $answer;
    }

    private function newToken(): string
    {
        return Str::random(48);
    }
}
