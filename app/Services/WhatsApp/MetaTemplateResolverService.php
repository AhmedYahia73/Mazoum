<?php

namespace App\Services\WhatsApp;

use App\Models\NewSetting;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MetaTemplateResolverService
{
    private const GRAPH_VERSION = 'v19.0';
    private const CACHE_TTL_SECONDS = 1800; // 30 minutes

    /**
     * Resolve Meta access token using project settings with env fallback.
     */
    public function resolveAccessToken(?string $phoneNumberId = null): ?string
    {
        $setting = Setting::first();
        if ($setting) {
            if ($phoneNumberId && !empty($setting->sa_phone_numer_id) && $phoneNumberId == $setting->sa_phone_numer_id) {
                $token = $setting->sa_access_token ?: $setting->access_token;
            } else {
                $token = $setting->access_token ?: $setting->sa_access_token;
            }
            if (!empty($token)) {
                return $token;
            }
        }

        return env('WHATSAPP_ACCESS_TOKEN')
            ?: env('WHATSAPP_TOKEN')
            ?: env('META_ACCESS_TOKEN')
            ?: null;
    }

    /**
     * Resolve WhatsApp Business Account ID (WABA_ID) for a specific phone setting.
     * Supports multiple WhatsApp numbers/WABAs automatically via META_BUSINESS_ID.
     */
    public function resolveWabaId(?NewSetting $newSetting = null, ?string $token = null, bool $forceRefresh = false): ?string
    {
        if ($newSetting) {
            foreach (['waba_id', 'whatsapp_business_account_id', 'business_account_id'] as $attr) {
                if (!empty($newSetting->{$attr})) {
                    return (string) $newSetting->{$attr};
                }
            }
        }

        // Auto-discover WABA_ID for this specific phone_numer_id from Meta Business Manager
        if ($newSetting && !empty($newSetting->phone_numer_id)) {
            $token = $token ?: $this->resolveAccessToken($newSetting->phone_numer_id);
            $discovered = $this->discoverWabaIdByPhoneNumberId(
                (string) $newSetting->phone_numer_id,
                $token,
                $forceRefresh
            );
            if (!empty($discovered)) {
                return $discovered;
            }
        }

        $setting = Setting::first();
        if ($setting) {
            foreach (['waba_id', 'whatsapp_business_account_id', 'business_account_id'] as $attr) {
                if (!empty($setting->{$attr})) {
                    return (string) $setting->{$attr};
                }
            }
        }

        $envWaba = env('WHATSAPP_WABA_ID')
            ?: env('META_WABA_ID')
            ?: env('WHATSAPP_BUSINESS_ACCOUNT_ID');

        return !empty($envWaba) ? (string) $envWaba : null;
    }

    /**
     * Auto-map phone_number_id => waba_id across all WhatsApp accounts owned by META_BUSINESS_ID.
     */
    private function discoverWabaIdByPhoneNumberId(string $phoneNumberId, ?string $token, bool $forceRefresh = false): ?string
    {
        $businessId = env('META_BUSINESS_ID') ?: env('WHATSAPP_BUSINESS_ID');
        if (empty($businessId) || empty($token)) {
            return null;
        }

        $cacheKey = "meta_waba_phone_map_{$businessId}";
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        try {
            $phoneToWaba = Cache::remember($cacheKey, 86400, function () use ($businessId, $token) {
                $url = sprintf(
                    'https://graph.facebook.com/%s/%s/owned_whatsapp_business_accounts',
                    self::GRAPH_VERSION,
                    $businessId
                );

                $response = Http::withToken($token)
                    ->timeout(10)
                    ->get($url, [
                        'limit' => 100,
                        'fields' => 'id,name,phone_numbers{id,display_phone_number}',
                    ]);

                if (!$response->successful()) {
                    Log::warning('Meta owned_whatsapp_business_accounts fetch failed', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                    return [];
                }

                $map = [];
                foreach ($response->json('data', []) as $waba) {
                    $wabaId = $waba['id'] ?? null;
                    if (!$wabaId) {
                        continue;
                    }
                    foreach ($waba['phone_numbers']['data'] ?? [] as $phone) {
                        $pid = $phone['id'] ?? null;
                        if ($pid) {
                            $map[(string) $pid] = (string) $wabaId;
                        }
                    }
                }

                return $map;
            });

            return $phoneToWaba[$phoneNumberId] ?? null;
        } catch (\Throwable $e) {
            Log::warning('Meta WABA discovery exception: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Fetch approved/all message templates from Meta Graph API (cached).
     *
     * @return array{templates: array<string, array>, source: string, synced: bool, error: ?string}
     */
    public function fetchTemplatesMap(?NewSetting $newSetting = null, bool $forceRefresh = false): array
    {
        $phoneNumberId = $newSetting?->phone_numer_id;
        $token = $this->resolveAccessToken($phoneNumberId);
        if (empty($token)) {
            return [
                'templates' => [],
                'source' => 'missing_token',
                'synced' => false,
                'error' => 'WhatsApp access token is missing.',
            ];
        }

        $wabaId = $this->resolveWabaId($newSetting, $token, $forceRefresh);
        if (empty($wabaId)) {
            return [
                'templates' => [],
                'source' => 'missing_waba_id',
                'synced' => false,
                'error' => 'WHATSAPP_WABA_ID or META_BUSINESS_ID is not configured.',
            ];
        }

        $cacheKey = "meta_whatsapp_templates_{$wabaId}";
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        try {
            $templates = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($wabaId, $token) {
                $url = sprintf(
                    'https://graph.facebook.com/%s/%s/message_templates',
                    self::GRAPH_VERSION,
                    $wabaId
                );

                $response = Http::withToken($token)
                    ->timeout(10)
                    ->get($url, [
                        'limit' => 250,
                        'fields' => 'id,name,language,category,status,components',
                    ]);

                if (!$response->successful()) {
                    Log::warning('Meta message_templates fetch failed', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                    throw new \RuntimeException('Meta API error: ' . $response->status());
                }

                $items = $response->json('data', []);
                $map = [];
                foreach ($items as $tpl) {
                    $name = $tpl['name'] ?? null;
                    if (!$name) {
                        continue;
                    }
                    // Prefer Arabic or first available definition for the same name
                    if (!isset($map[$name]) || ($tpl['language'] ?? '') === 'ar') {
                        $map[$name] = $tpl;
                    }
                }

                return $map;
            });

            return [
                'templates' => is_array($templates) ? $templates : [],
                'source' => 'meta_api',
                'synced' => true,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            Log::warning('MetaTemplateResolverService exception: ' . $e->getMessage());
            return [
                'templates' => [],
                'source' => 'api_error',
                'synced' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Build rich WhatsApp-like template details for a message.
     */
    public function buildTemplateDetails(
        ?string $templateName,
        array $templatesMap,
        ?array $metaPayload = null
    ): ?array {
        if (empty($templateName)) {
            return null;
        }

        $storedParams = $this->extractStoredParams($metaPayload);
        $definition = $templatesMap[$templateName] ?? null;

        if (!$definition) {
            return [
                'name' => $templateName,
                'language' => null,
                'category' => null,
                'approval_status' => null,
                'header' => null,
                'body' => null,
                'rendered_body' => null,
                'footer' => null,
                'buttons' => [],
                'parameters' => $storedParams,
                'source' => 'local_only',
            ];
        }

        $header = null;
        $bodyText = null;
        $footerText = null;
        $buttons = [];

        foreach ($definition['components'] ?? [] as $component) {
            $type = strtoupper((string) ($component['type'] ?? ''));

            if ($type === 'HEADER') {
                $header = [
                    'type' => strtolower((string) ($component['format'] ?? 'text')),
                    'text' => $component['text'] ?? null,
                ];
            } elseif ($type === 'BODY') {
                $bodyText = $component['text'] ?? null;
            } elseif ($type === 'FOOTER') {
                $footerText = $component['text'] ?? null;
            } elseif ($type === 'BUTTONS') {
                foreach ($component['buttons'] ?? [] as $btn) {
                    $buttons[] = [
                        'type' => strtolower((string) ($btn['type'] ?? 'quick_reply')),
                        'text' => $btn['text'] ?? '',
                        'url' => $btn['url'] ?? null,
                        'phone_number' => $btn['phone_number'] ?? null,
                    ];
                }
            }
        }

        $renderedBody = $this->renderBodyVariables($bodyText, $storedParams);

        return [
            'name' => $definition['name'] ?? $templateName,
            'language' => $definition['language'] ?? null,
            'category' => $definition['category'] ?? null,
            'approval_status' => $definition['status'] ?? null,
            'header' => $header,
            'body' => $bodyText,
            'rendered_body' => $renderedBody,
            'footer' => $footerText,
            'buttons' => $buttons,
            'parameters' => $storedParams,
            'source' => 'meta_api',
        ];
    }

    /**
     * Extract stored template variables from meta_payload if present.
     */
    private function extractStoredParams(?array $metaPayload): array
    {
        if (!$metaPayload) {
            return [];
        }

        if (isset($metaPayload['template_params']) && is_array($metaPayload['template_params'])) {
            return array_values($metaPayload['template_params']);
        }

        return [];
    }

    /**
     * Replace {{1}}, {{2}}, ... placeholders with stored parameters.
     */
    private function renderBodyVariables(?string $body, array $params): ?string
    {
        if ($body === null || empty($params)) {
            return $body;
        }

        $rendered = $body;
        foreach ($params as $index => $value) {
            $placeholder = '{{' . ($index + 1) . '}}';
            $rendered = str_replace($placeholder, (string) $value, $rendered);
        }

        return $rendered;
    }
}
