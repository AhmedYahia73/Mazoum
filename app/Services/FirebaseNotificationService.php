<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FirebaseNotificationService
{
    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';
    private const TOKEN_CACHE_KEY = 'firebase_fcm_access_token';
    private const DEEP_LINK_SCHEME = 'mazoom://';

    /**
     * Map notification types to a consistent mobile deep-link route segment.
     */
    private const TYPE_ROUTE_MAP = [
        'event'            => 'event',
        'event_invitation' => 'event',
        'accept_event'     => 'event',
        'refuse_event'     => 'event',
        'event-msg'        => 'event-messages',
        'chat'             => 'support-chat',
        'user_chat'        => 'support-chat',
        'support_chat'     => 'support-chat',
        'custom_event'     => 'custom-event',
        'custom-event'     => 'custom-event',
        'support_call'     => 'support-call',
        'support-call'     => 'support-call',
    ];

    /**
     * Build a consistent mazoom:// deep link for any notification type.
     */
    public static function buildDeepLink(?string $type, $itemId = null, $fallbackId = null): string
    {
        $normalizedType = strtolower(trim((string) $type));
        $route = self::TYPE_ROUTE_MAP[$normalizedType] ?? str_replace('_', '-', $normalizedType);

        if ($route === '') {
            return $fallbackId !== null && $fallbackId !== ''
                ? self::DEEP_LINK_SCHEME . 'notifications/' . $fallbackId
                : self::DEEP_LINK_SCHEME . 'notifications';
        }

        if ($route === 'support-chat') {
            return self::DEEP_LINK_SCHEME . 'support-chat';
        }

        if ($itemId !== null && $itemId !== '' && (string) $itemId !== '0') {
            return self::DEEP_LINK_SCHEME . "{$route}/{$itemId}";
        }

        return self::DEEP_LINK_SCHEME . $route;
    }

    /**
     * Send a standard notification + data push to a single FCM device token via FCM HTTP v1 API.
     */
    public function sendToToken(string $deviceToken, string $title, string $body, array $data = []): bool
    {
        $message = [
            'notification' => [
                'title' => $title,
                'body' => $body,
            ],
        ];

        $stringData = $this->stringifyData($data);
        if ($stringData !== []) {
            $message['data'] = $stringData;
        }

        return $this->sendMessagePayload($deviceToken, $message);
    }

    /**
     * Send a data-only push (no notification object) to a single FCM device token.
     */
    public function sendDataOnlyToToken(string $deviceToken, array $data, array $android = []): bool
    {
        $message = [
            'data' => $this->stringifyData($data),
        ];

        if ($android !== []) {
            $message['android'] = $android;
        }

        return $this->sendMessagePayload($deviceToken, $message);
    }

    /**
     * Dispatch an FCM HTTP v1 message payload to a single device token.
     */
    private function sendMessagePayload(string $deviceToken, array $message): bool
    {
        $deviceToken = trim($deviceToken);
        if ($deviceToken === '') {
            return false;
        }

        try {
            $credentials = $this->loadCredentials();
            $projectId = $credentials['project_id'] ?? null;
            if (!$projectId) {
                Log::warning('Firebase credentials missing project_id.');
                return false;
            }

            $accessToken = $this->getAccessToken($credentials);
            $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
            $message['token'] = $deviceToken;

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post($endpoint, ['message' => $message]);

            if ($response->failed()) {
                Log::warning('FCM send failed.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('FCM send exception: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Load and decode the Firebase service account JSON file.
     */
    private function loadCredentials(): array
    {
        $configuredPath = config('services.firebase.credentials');
        if (!$configuredPath) {
            throw new RuntimeException('FIREBASE_CREDENTIALS is not configured.');
        }

        $path = file_exists($configuredPath) ? $configuredPath : base_path($configuredPath);
        if (!is_file($path)) {
            throw new RuntimeException("Firebase credentials file not found at: {$path}");
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (!is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            throw new RuntimeException('Invalid Firebase service account JSON.');
        }

        return $decoded;
    }

    /**
     * Retrieve a cached Google OAuth2 access token or mint a new one using the service account JWT.
     */
    private function getAccessToken(array $credentials): string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, now()->addMinutes(55), function () use ($credentials) {
            $now = time();
            $tokenUri = $credentials['token_uri'] ?? self::DEFAULT_TOKEN_URI;

            $header = $this->base64UrlEncode(json_encode([
                'alg' => 'RS256',
                'typ' => 'JWT',
            ]));

            $claims = $this->base64UrlEncode(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::FCM_SCOPE,
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $unsignedJwt = "{$header}.{$claims}";
            $signature = '';
            $signed = openssl_sign($unsignedJwt, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256);

            if (!$signed) {
                throw new RuntimeException('Failed to sign Firebase JWT.');
            }

            $jwt = $unsignedJwt . '.' . $this->base64UrlEncode($signature);

            $response = Http::asForm()
                ->timeout(10)
                ->post($tokenUri, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if ($response->failed()) {
                throw new RuntimeException('Failed to obtain Firebase OAuth2 token: ' . $response->body());
            }

            $accessToken = $response->json('access_token');
            if (!$accessToken) {
                throw new RuntimeException('Firebase OAuth2 response did not contain access_token.');
            }

            return $accessToken;
        });
    }

    /**
     * Convert all data payload values to strings as required by FCM HTTP v1.
     */
    private function stringifyData(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $result[(string) $key] = is_scalar($value) ? (string) $value : json_encode($value);
        }

        return $result;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
