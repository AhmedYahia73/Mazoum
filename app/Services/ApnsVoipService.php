<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ApnsVoipService
{
    public const ALLOWED_ACTIONS = [
        'incoming',
        'cancelled',
        'missed',
        'ended',
    ];

    private const PRODUCTION_HOST = 'https://api.push.apple.com';
    private const SANDBOX_HOST = 'https://api.sandbox.push.apple.com';
    private const JWT_CACHE_MINUTES = 30;
    private const CONNECT_TIMEOUT_SECONDS = 5;
    private const REQUEST_TIMEOUT_SECONDS = 8;

    /**
     * Send a VoIP push for an incoming call or stop-ringing signal directly to APNs over HTTP/2.
     *
     * @return array{
     *     delivered: bool,
     *     status: int,
     *     apns_id: ?string,
     *     reason: ?string,
     *     should_clear: bool,
     *     should_retry: bool
     * }
     */
    public function sendCallPush(
        string $voipToken,
        string $action,
        string $channelName,
        string $callerName = 'الدعم الفني',
        string $callType = 'voice',
        ?int $userId = null
    ): array {
        $voipToken = trim($voipToken);

        if ($voipToken === '') {
            return $this->buildResult(false, 0, null, 'EmptyVoipToken', false, false);
        }

        if (!in_array($action, self::ALLOWED_ACTIONS, true)) {
            Log::warning('APNs VoIP push rejected due to disallowed action.', [
                'action'       => $action,
                'channel_name' => $channelName,
                'user_id'      => $userId,
            ]);

            return $this->buildResult(false, 0, null, 'DisallowedAction', false, false);
        }

        if (trim($channelName) === '') {
            Log::warning('APNs VoIP push skipped: channel_name is required.', [
                'action'  => $action,
                'user_id' => $userId,
            ]);

            return $this->buildResult(false, 0, null, 'MissingChannelName', false, false);
        }

        $callType = $callType === 'video' ? 'video' : 'voice';

        try {
            $config = $this->loadConfig();
            $jwt = $this->getProviderJwt($config);
            $host = $config['production'] ? self::PRODUCTION_HOST : self::SANDBOX_HOST;
            $url = "{$host}/3/device/{$voipToken}";

            $payload = json_encode([
                'aps'          => new \stdClass(),
                'action'       => $action,
                'channel_name' => $channelName,
                'caller_name'  => $callerName !== '' ? $callerName : 'الدعم الفني',
                'call_type'    => $callType,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($payload === false) {
                throw new RuntimeException('Failed to encode APNs VoIP payload.');
            }

            $response = $this->sendHttp2Request($url, $jwt, $config['topic'], $payload);

            return $this->handleResponse(
                $response['status'],
                $response['apns_id'],
                $response['body'],
                $response['curl_error'],
                [
                    'user_id'      => $userId,
                    'action'       => $action,
                    'channel_name' => $channelName,
                    'environment'  => $config['production'] ? 'production' : 'sandbox',
                ]
            );
        } catch (\Throwable $e) {
            Log::error('APNs VoIP push exception.', [
                'user_id'      => $userId,
                'action'       => $action,
                'channel_name' => $channelName,
                'error'        => $e->getMessage(),
            ]);

            return $this->buildResult(false, 0, null, 'Exception', false, false);
        }
    }

    /**
     * Retrieve a cached ES256 provider JWT (refreshed every 30 minutes).
     * Never generates a JWT per request to avoid TooManyProviderTokenUpdates.
     */
    protected function getProviderJwt(array $config): string
    {
        $cacheKey = 'apns_voip_jwt_' . md5($config['key_id'] . '|' . $config['team_id']);

        return Cache::remember($cacheKey, now()->addMinutes(self::JWT_CACHE_MINUTES), function () use ($config) {
            $privateKey = $this->loadPrivateKey($config);

            $header = $this->base64UrlEncode(json_encode([
                'alg' => 'ES256',
                'kid' => $config['key_id'],
            ], JSON_UNESCAPED_SLASHES));

            $claims = $this->base64UrlEncode(json_encode([
                'iss' => $config['team_id'],
                'iat' => time(),
            ], JSON_UNESCAPED_SLASHES));

            $unsignedJwt = "{$header}.{$claims}";
            $derSignature = '';

            $keyResource = openssl_pkey_get_private($privateKey);
            if ($keyResource === false) {
                throw new RuntimeException('Unable to parse APNs private key (.p8).');
            }

            $signed = openssl_sign($unsignedJwt, $derSignature, $keyResource, OPENSSL_ALGO_SHA256);
            if (!$signed) {
                throw new RuntimeException('Failed to sign APNs provider JWT with ES256.');
            }

            $rawSignature = $this->derSignatureToRawEs256($derSignature);

            return $unsignedJwt . '.' . $this->base64UrlEncode($rawSignature);
        });
    }

    /**
     * Execute the HTTP/2 POST request to APNs using cURL.
     *
     * @return array{status: int, apns_id: ?string, body: string, curl_error: ?string}
     */
    protected function sendHttp2Request(string $url, string $jwt, string $topic, string $payload): array
    {
        $apnsId = null;

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL handle for APNs.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_2_0,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT        => self::REQUEST_TIMEOUT_SECONDS,
            CURLOPT_HTTPHEADER     => [
                'authorization: bearer ' . $jwt,
                'apns-topic: ' . $topic,
                'apns-push-type: voip',
                'apns-priority: 10',
                'apns-expiration: 0',
                'content-type: application/json',
            ],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$apnsId): int {
                $length = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2 && strtolower(trim($parts[0])) === 'apns-id') {
                    $apnsId = trim($parts[1]);
                }

                return $length;
            },
        ]);

        $body = curl_exec($ch);
        $curlError = curl_errno($ch) !== 0 ? curl_error($ch) : null;
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'status'     => $status,
            'apns_id'    => $apnsId,
            'body'       => is_string($body) ? $body : '',
            'curl_error' => $curlError,
        ];
    }

    /**
     * Interpret APNs HTTP status and reason, and log without sensitive values.
     */
    protected function handleResponse(
        int $status,
        ?string $apnsId,
        string $body,
        ?string $curlError,
        array $context
    ): array {
        $reason = null;
        if ($body !== '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded) && isset($decoded['reason'])) {
                $reason = (string) $decoded['reason'];
            }
        }

        if ($curlError !== null && $status === 0) {
            $reason = $reason ?: $curlError;
        }

        $logContext = array_merge($context, [
            'status'  => $status,
            'apns_id' => $apnsId,
            'reason'  => $reason,
        ]);

        if ($status === 200) {
            Log::info('APNs VoIP push delivered.', $logContext);
            return $this->buildResult(true, $status, $apnsId, $reason, false, false);
        }

        if ($status === 410 || ($status === 400 && $reason === 'BadDeviceToken')) {
            Log::warning('APNs VoIP token invalid or unregistered; marking for removal.', $logContext);
            return $this->buildResult(false, $status, $apnsId, $reason, true, false);
        }

        if ($status === 403) {
            Log::error('APNs VoIP push rejected (403): check APNs JWT, key ID, team ID, or .p8 key.', $logContext);
            return $this->buildResult(false, $status, $apnsId, $reason, false, false);
        }

        if ($status === 429 || $status >= 500 || ($status === 0 && $curlError !== null)) {
            Log::warning('APNs VoIP push transient failure; eligible for retry.', $logContext);
            return $this->buildResult(false, $status, $apnsId, $reason, false, true);
        }

        Log::warning('APNs VoIP push failed.', $logContext);
        return $this->buildResult(false, $status, $apnsId, $reason, false, false);
    }

    /**
     * Load and validate APNs configuration from config/services.php.
     */
    protected function loadConfig(): array
    {
        $keyId = trim((string) config('services.apns.key_id'));
        $teamId = trim((string) config('services.apns.team_id'));
        $bundleId = trim((string) config('services.apns.bundle_id'));
        $keyPath = trim((string) config('services.apns.private_key_path'));
        $keyBase64 = trim((string) config('services.apns.private_key_base64'));
        $production = (bool) config('services.apns.production', true);

        if ($keyId === '' || $teamId === '' || $bundleId === '') {
            throw new RuntimeException('APNS_KEY_ID, APNS_TEAM_ID, and APNS_BUNDLE_ID must be configured.');
        }

        if ($keyPath === '' && $keyBase64 === '') {
            throw new RuntimeException('Either APNS_PRIVATE_KEY_PATH or APNS_PRIVATE_KEY_BASE64 must be configured.');
        }

        return [
            'key_id'             => $keyId,
            'team_id'            => $teamId,
            'bundle_id'          => $bundleId,
            'topic'              => $bundleId . '.voip',
            'private_key_path'   => $keyPath,
            'private_key_base64' => $keyBase64,
            'production'         => $production,
        ];
    }

    /**
     * Read the .p8 private key contents from base64 env or file path.
     */
    protected function loadPrivateKey(array $config): string
    {
        if ($config['private_key_base64'] !== '') {
            $decoded = base64_decode($config['private_key_base64'], true);
            if ($decoded === false || trim($decoded) === '') {
                throw new RuntimeException('APNS_PRIVATE_KEY_BASE64 is not valid base64.');
            }

            return $decoded;
        }

        $configuredPath = $config['private_key_path'];
        $path = file_exists($configuredPath) ? $configuredPath : base_path($configuredPath);

        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("APNs private key file not found or unreadable at: {$path}");
        }

        $contents = file_get_contents($path);
        if ($contents === false || trim($contents) === '') {
            throw new RuntimeException('APNs private key file is empty.');
        }

        return $contents;
    }

    /**
     * Convert an ASN.1 DER ECDSA signature from openssl_sign() to raw 64-byte IEEE P1363 format (R || S) for ES256 JWS.
     */
    protected function derSignatureToRawEs256(string $der): string
    {
        $offset = 0;
        if (!isset($der[$offset]) || ord($der[$offset++]) !== 0x30) {
            throw new RuntimeException('Invalid DER signature sequence.');
        }

        $this->readDerLength($der, $offset);

        $r = $this->readDerInteger($der, $offset);
        $s = $this->readDerInteger($der, $offset);

        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

        if (strlen($r) !== 32 || strlen($s) !== 32) {
            throw new RuntimeException('Invalid ES256 signature component length.');
        }

        return $r . $s;
    }

    private function readDerLength(string $der, int &$offset): int
    {
        $length = ord($der[$offset++]);
        if (($length & 0x80) === 0) {
            return $length;
        }

        $numBytes = $length & 0x7f;
        $length = 0;
        for ($i = 0; $i < $numBytes; $i++) {
            $length = ($length << 8) | ord($der[$offset++]);
        }

        return $length;
    }

    private function readDerInteger(string $der, int &$offset): string
    {
        if (!isset($der[$offset]) || ord($der[$offset++]) !== 0x02) {
            throw new RuntimeException('Invalid DER integer marker.');
        }

        $length = $this->readDerLength($der, $offset);
        $value = substr($der, $offset, $length);
        $offset += $length;

        return $value;
    }

    private function buildResult(
        bool $delivered,
        int $status,
        ?string $apnsId,
        ?string $reason,
        bool $shouldClear,
        bool $shouldRetry
    ): array {
        return [
            'delivered'    => $delivered,
            'status'       => $status,
            'apns_id'      => $apnsId,
            'reason'       => $reason,
            'should_clear' => $shouldClear,
            'should_retry' => $shouldRetry,
        ];
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
