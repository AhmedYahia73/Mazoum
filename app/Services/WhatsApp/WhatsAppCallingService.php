<?php

namespace App\Services\WhatsApp;

use App\Models\NewSetting;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;

class WhatsAppCallingService
{
    private const GRAPH_VERSION = 'v21.0';

    /**
     * Resolve Meta Graph API access token for a given NewSetting.
     */
    public static function resolveAccessToken(NewSetting $setting): ?string
    {
        $global = Setting::first();
        if ($global) {
            $isSaudi = ($global->sa_phone_numer_id && $setting->phone_numer_id == $global->sa_phone_numer_id)
                || ($setting->country && $setting->country->time_zone === 'Asia/Riyadh')
                || ((int) $setting->country_id === 2);

            if ($isSaudi && !empty($global->sa_access_token)) {
                return $global->sa_access_token;
            }
            if (!empty($global->access_token)) {
                return $global->access_token;
            }
            if (!empty($global->sa_access_token)) {
                return $global->sa_access_token;
            }
        }

        return env('WHATSAPP_ACCESS_TOKEN');
    }

    /**
     * Normalize phone number to digits only.
     */
    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/[^0-9]/', '', trim($phone));
    }

    /**
     * Check whether the business has active permission to call a WhatsApp user.
     * GET /{version}/{phone_number_id}/call_permissions?user_wa_id={phone}
     */
    public static function checkCallPermission(NewSetting $setting, string $phone): array
    {
        $token = self::resolveAccessToken($setting);
        $phone = self::normalizePhone($phone);
        $url = sprintf('https://graph.facebook.com/%s/%s/call_permissions', self::GRAPH_VERSION, $setting->phone_numer_id);

        $response = Http::withToken($token)->get($url, [
            'user_wa_id' => $phone,
        ]);

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $response->json(),
        ];
    }

    /**
     * Enable/configure WhatsApp Calling settings on the phone number.
     * POST /{version}/{phone_number_id}/settings
     */
    public static function enableCalling(NewSetting $setting, array $callingConfig = []): array
    {
        $token = self::resolveAccessToken($setting);
        $url = sprintf('https://graph.facebook.com/%s/%s/settings', self::GRAPH_VERSION, $setting->phone_numer_id);

        $payload = [
            'calling' => array_merge([
                'status' => 'ENABLED',
                'call_icon_visibility' => 'DEFAULT',
                'callback_permission_status' => 'ENABLED',
            ], $callingConfig),
        ];

        $response = Http::withToken($token)->post($url, $payload);

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $response->json(),
        ];
    }

    /**
     * Send an approved call_permission_request template to obtain outbound call consent.
     * POST /{version}/{phone_number_id}/messages
     */
    public static function sendCallPermissionRequest(
        NewSetting $setting,
        string $phone,
        string $templateName,
        string $language = 'ar',
        array $components = []
    ): array {
        $token = self::resolveAccessToken($setting);
        $phone = self::normalizePhone($phone);
        $url = sprintf('https://graph.facebook.com/%s/%s/messages', self::GRAPH_VERSION, $setting->phone_numer_id);

        $template = [
            'name' => $templateName,
            'language' => ['code' => $language],
        ];
        if (!empty($components)) {
            $template['components'] = $components;
        }

        $response = Http::withToken($token)->post($url, [
            'messaging_product' => 'whatsapp',
            'to' => $phone,
            'type' => 'template',
            'template' => $template,
        ]);

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $response->json(),
        ];
    }

    /**
     * Initiate a business-initiated WhatsApp voice call (action = connect).
     * POST /{version}/{phone_number_id}/calls
     */
    public static function connectCall(
        NewSetting $setting,
        string $phone,
        ?array $session = null,
        ?string $callId = null
    ): array {
        $token = self::resolveAccessToken($setting);
        $phone = self::normalizePhone($phone);
        $url = sprintf('https://graph.facebook.com/%s/%s/calls', self::GRAPH_VERSION, $setting->phone_numer_id);

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $phone,
            'action' => 'connect',
        ];

        if (!empty($session)) {
            $payload['session'] = $session;
        }
        if (!empty($callId)) {
            $payload['call_id'] = $callId;
        }

        $response = Http::withToken($token)->post($url, $payload);

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $response->json(),
        ];
    }

    /**
     * Manage an active/incoming WhatsApp call (pre_accept, accept, reject, terminate).
     * POST /{version}/{phone_number_id}/calls
     */
    public static function callAction(
        NewSetting $setting,
        string $callId,
        string $action,
        ?array $session = null
    ): array {
        $token = self::resolveAccessToken($setting);
        $url = sprintf('https://graph.facebook.com/%s/%s/calls', self::GRAPH_VERSION, $setting->phone_numer_id);

        $payload = [
            'messaging_product' => 'whatsapp',
            'call_id' => $callId,
            'action' => $action,
        ];

        if (!empty($session)) {
            $payload['session'] = $session;
        }

        $response = Http::withToken($token)->post($url, $payload);

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $response->json(),
        ];
    }

    /**
     * Send a free-form WhatsApp text message (used e.g. for confirming call permission).
     */
    public static function sendTextMessage(string $phoneNumberId, string $token, string $to, string $text): array
    {
        $to = self::normalizePhone($to);
        $url = sprintf('https://graph.facebook.com/%s/%s/messages', self::GRAPH_VERSION, $phoneNumberId);

        $response = Http::withToken($token)->post($url, [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $text,
            ],
        ]);

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $response->json(),
        ];
    }
}
