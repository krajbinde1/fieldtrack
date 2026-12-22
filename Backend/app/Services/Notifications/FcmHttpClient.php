<?php

namespace App\Services\Notifications;

use App\Models\DeviceToken;
use App\Support\NotificationRoutes;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * FCM HTTP v1 sender. In-app notifications are stored even when this is not configured.
 */
final class FcmHttpClient
{
    public function isConfigured(): bool
    {
        if (! config('firebase.enabled', false)) {
            return false;
        }

        return $this->projectId() !== '' && $this->credentialsPath() !== null;
    }

    /**
     * @param  list<string>  $tokens
     * @param  array<string, string>  $notification
     * @param  array<string, mixed>  $data
     */
    public function sendToTokens(array $tokens, array $notification, array $data = []): void
    {
        $tokens = array_values(array_unique(array_filter($tokens, fn (mixed $token): bool => is_string($token) && $token !== '')));
        if ($tokens === [] || ! $this->isConfigured()) {
            return;
        }

        $deliver = function () use ($tokens, $notification, $data): void {
            $this->deliver($tokens, $notification, $data);
        };

        if (DB::transactionLevel() > 0 && ! app()->runningUnitTests()) {
            DB::afterCommit($deliver);

            return;
        }

        $deliver();
    }

    /**
     * @param  list<string>  $tokens
     * @param  array<string, string>  $notification
     * @param  array<string, mixed>  $data
     */
    private function deliver(array $tokens, array $notification, array $data): void
    {
        $active = DeviceToken::query()
            ->whereIn('token', $tokens)
            ->pluck('token')
            ->all();
        if ($active === []) {
            return;
        }

        try {
            $accessToken = $this->accessToken();
        } catch (Throwable $exception) {
            Log::warning('Push notification authentication failed.', [
                'reason' => $exception instanceof ConnectionException ? 'connection' : 'authentication',
            ]);

            return;
        }

        $type = (string) ($data['type'] ?? '');
        $payload = $this->stringData($data);
        $urgent = NotificationRoutes::urgent($type);
        foreach ($active as $token) {
            $this->sendOne($accessToken, $token, $notification, $payload, $type, $urgent);
        }
    }

    /**
     * @param  array<string, string>  $notification
     * @param  array<string, string>  $data
     */
    private function sendOne(string $accessToken, string $token, array $notification, array $data, string $type, bool $urgent): void
    {
        $attempt = 0;
        while ($attempt < 3) {
            $attempt++;
            try {
                $androidNotification = [
                    'channel_id' => NotificationRoutes::channel($type),
                    'notification_priority' => $urgent ? 'PRIORITY_HIGH' : 'PRIORITY_DEFAULT',
                ];
                if ($urgent) {
                    $androidNotification['sound'] = 'default';
                }

                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->timeout(10)
                    ->connectTimeout(5)
                    ->post($this->endpoint(), [
                        'message' => [
                            'token' => $token,
                            'notification' => [
                                'title' => (string) ($notification['title'] ?? ''),
                                'body' => (string) ($notification['body'] ?? ''),
                            ],
                            'data' => $data,
                            'android' => [
                                'priority' => $urgent ? 'HIGH' : 'NORMAL',
                                'notification' => $androidNotification,
                            ],
                        ],
                    ]);
            } catch (ConnectionException) {
                if ($attempt < 3) {
                    $this->pause($attempt);

                    continue;
                }
                Log::warning('Push notification was not delivered.', ['reason' => 'connection']);

                return;
            }

            if ($response->successful()) {
                return;
            }

            if ($this->tokenIsPermanentlyInvalid($response)) {
                DeviceToken::query()->where('token', $token)->delete();
                Log::warning('Removed a permanently invalid push registration.');

                return;
            }

            if (in_array($response->status(), [429, 500, 502, 503, 504], true) && $attempt < 3) {
                $this->pause($attempt);

                continue;
            }

            Log::warning('Push notification was not delivered.', [
                'status' => $response->status(),
                'reason' => (string) data_get($response->json(), 'error.status', 'request_failed'),
            ]);

            return;
        }
    }

    private function tokenIsPermanentlyInvalid(Response $response): bool
    {
        $code = strtoupper((string) data_get($response->json(), 'error.details.0.errorCode'));
        $message = strtolower((string) data_get($response->json(), 'error.message'));
        if ($code === 'UNREGISTERED' || $response->status() === 404) {
            return true;
        }

        return $response->status() === 400 && str_contains($message, 'registration token');
    }

    private function accessToken(): string
    {
        $path = (string) $this->credentialsPath();
        $key = 'firebase.messaging.token.'.hash('sha256', $path);

        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $credentials = json_decode((string) file_get_contents($path), true);
        if (! is_array($credentials) || ! isset($credentials['client_email'], $credentials['private_key'])) {
            throw new \RuntimeException('Firebase credentials are incomplete.');
        }

        $now = time();
        $header = $this->base64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = $this->base64(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        $unsigned = $header.'.'.$claim;
        openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);
        $jwt = $unsigned.'.'.$this->base64($signature);

        $response = Http::asForm()
            ->timeout(10)
            ->connectTimeout(5)
            ->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ])
            ->throw();

        $token = (string) $response->json('access_token');
        $ttl = max(60, ((int) $response->json('expires_in', 3600)) - 300);
        Cache::put($key, $token, now()->addSeconds($ttl));

        return $token;
    }

    private function endpoint(): string
    {
        return 'https://fcm.googleapis.com/v1/projects/'.$this->projectId().'/messages:send';
    }

    private function projectId(): string
    {
        return trim((string) config('firebase.project_id'));
    }

    public function credentialsPath(): ?string
    {
        $configured = trim((string) config('firebase.credentials'));
        if ($configured === '') {
            return null;
        }

        if (is_file($configured)) {
            return $configured;
        }

        $relative = base_path($configured);

        return is_file($relative) ? $relative : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function stringData(array $data): array
    {
        $payload = [];
        foreach ($data as $key => $value) {
            if (is_array($value) || is_object($value) || $value === null) {
                continue;
            }
            $payload[(string) $key] = (string) $value;
        }

        return $payload;
    }

    private function pause(int $attempt): void
    {
        if (! app()->runningUnitTests()) {
            usleep($attempt * 200000);
        }
    }

    private function base64(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
