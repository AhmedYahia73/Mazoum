<?php

namespace App\Services\WhatsApp;

use App\Models\Events;
use App\Models\EventUsers;
use App\Models\NewSetting;
use App\Models\Setting;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;

class SimpleTemplateService
{
    /**
     * Send a variable-free, button-free WhatsApp template to a list of event_user IDs.
     *
     * @param  array<int, int|string>  $eventUserIds
     */
    public function sendToEventUsers(
        array $eventUserIds,
        string $templateName,
        string $language = 'ar',
        ?string $overridePhoneNumberId = null,
        ?string $overrideToken = null
    ): array {
        $uniqueIds = array_values(array_unique($eventUserIds));
        $eventUsers = EventUsers::with('event')
            ->whereIn('id', $uniqueIds)
            ->get()
            ->keyBy('id');

        $results = [];
        $successCount = 0;
        $failedCount = 0;

        foreach ($uniqueIds as $eventUserId) {
            $eventUser = $eventUsers->get($eventUserId);
            if (!$eventUser) {
                $failedCount++;
                $results[] = [
                    'event_user_id' => $eventUserId,
                    'status' => 'error',
                    'message' => 'Event user not found',
                ];
                continue;
            }

            $rawMobile = $eventUser->mobile ?: $eventUser->phone_number;
            $phone = preg_replace('/[^0-9]/', '', (string) $rawMobile);
            if (empty($phone)) {
                $failedCount++;
                $results[] = [
                    'event_user_id' => $eventUser->id,
                    'name' => $eventUser->name,
                    'status' => 'error',
                    'message' => 'Mobile number not found for event user',
                ];
                continue;
            }

            $credentials = $this->resolveCredentials($eventUser->event, $overridePhoneNumberId, $overrideToken);
            if (empty($credentials['phone_number_id']) || empty($credentials['token'])) {
                $failedCount++;
                $results[] = [
                    'event_user_id' => $eventUser->id,
                    'name' => $eventUser->name,
                    'mobile' => $phone,
                    'status' => 'error',
                    'message' => 'WhatsApp credentials (phone_numer_id or access_token) are missing',
                ];
                continue;
            }

            $result = $this->dispatchTemplate(
                $eventUser,
                $phone,
                $templateName,
                $language,
                $credentials['phone_number_id'],
                $credentials['token']
            );

            if ($result['status'] === 'success') {
                $successCount++;
            } else {
                $failedCount++;
            }

            $results[] = $result;
        }

        return [
            'template' => $templateName,
            'language' => $language,
            'total' => count($uniqueIds),
            'success' => $successCount,
            'failed' => $failedCount,
            'results' => $results,
        ];
    }

    /**
     * Dispatch the template to a single recipient and normalize the outcome.
     */
    protected function dispatchTemplate(
        EventUsers $eventUser,
        string $phone,
        string $templateName,
        string $language,
        string $phoneNumberId,
        string $token
    ): array {
        try {
            $response = SendMessageTemplate($phone, $templateName, $language, $phoneNumberId, $token);
            $statusCode = $response ? $response->getStatusCode() : 500;
            $body = $response ? json_decode($response->getBody()->getContents(), true) : null;
            $messageId = $body['messages'][0]['id'] ?? null;

            if ($statusCode === 200 || $statusCode === 201) {
                if (function_exists('log_sent_watts_message')) {
                    log_sent_watts_message($phone, $templateName, $messageId, $eventUser->name, $phoneNumberId);
                }

                return [
                    'event_user_id' => $eventUser->id,
                    'name' => $eventUser->name,
                    'mobile' => $phone,
                    'status' => 'success',
                    'message_id' => $messageId,
                    'phone_numer_id_used' => $phoneNumberId,
                    'meta_response' => $body,
                ];
            }

            return [
                'event_user_id' => $eventUser->id,
                'name' => $eventUser->name,
                'mobile' => $phone,
                'status' => 'error',
                'status_code' => $statusCode,
                'phone_numer_id_used' => $phoneNumberId,
                'response' => $body,
            ];
        } catch (ClientException|RequestException $e) {
            $response = method_exists($e, 'getResponse') ? $e->getResponse() : null;
            $statusCode = $response ? $response->getStatusCode() : 400;
            $body = $response ? json_decode($response->getBody()->getContents(), true) : null;

            Log::error("WhatsApp API Error ({$templateName}) for event_user {$eventUser->id}: " . $e->getMessage());

            return [
                'event_user_id' => $eventUser->id,
                'name' => $eventUser->name,
                'mobile' => $phone,
                'status' => 'error',
                'status_code' => $statusCode,
                'phone_numer_id_used' => $phoneNumberId,
                'error' => $body ?? $e->getMessage(),
            ];
        } catch (\Throwable $e) {
            Log::error("Error sending {$templateName} to event_user {$eventUser->id}: " . $e->getMessage());

            return [
                'event_user_id' => $eventUser->id,
                'name' => $eventUser->name,
                'mobile' => $phone,
                'status' => 'error',
                'phone_numer_id_used' => $phoneNumberId,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Resolve WhatsApp phone_number_id and access token from overrides, event, or settings.
     *
     * @return array{phone_number_id: ?string, token: ?string}
     */
    protected function resolveCredentials(
        ?Events $event,
        ?string $overridePhoneNumberId = null,
        ?string $overrideToken = null
    ): array {
        $phoneNumberId = $overridePhoneNumberId;
        $token = $overrideToken;

        if ($event && function_exists('get_whats_setting')) {
            $whats = get_whats_setting($event);
            $token = $token ?: ($whats['token'] ?? null);
            $phoneNumberId = $phoneNumberId ?: ($whats['phone_numer_id'] ?? null);
        }

        if (empty($phoneNumberId) && $event && !empty($event->phone_setting_id)) {
            $newSetting = NewSetting::find($event->phone_setting_id);
            if ($newSetting && !empty($newSetting->phone_numer_id)) {
                $phoneNumberId = $newSetting->phone_numer_id;
            }
        }

        if (empty($phoneNumberId) && $event && !empty($event->country_id)) {
            $newSetting = NewSetting::where('country_id', $event->country_id)->where('status', 1)->first()
                ?? NewSetting::where('country_id', $event->country_id)->first();
            if ($newSetting && !empty($newSetting->phone_numer_id)) {
                $phoneNumberId = $newSetting->phone_numer_id;
            }
        }

        if (empty($phoneNumberId)) {
            $activeSetting = NewSetting::where('status', 1)->first() ?? NewSetting::first();
            if ($activeSetting && !empty($activeSetting->phone_numer_id)) {
                $phoneNumberId = $activeSetting->phone_numer_id;
            }
        }

        $generalSetting = Setting::first();
        if (empty($phoneNumberId) && $generalSetting) {
            $phoneNumberId = $generalSetting->phone_numer_id ?: $generalSetting->sa_phone_numer_id;
        }

        if (empty($token) && $generalSetting) {
            if ($phoneNumberId && $generalSetting->sa_phone_numer_id && $phoneNumberId == $generalSetting->sa_phone_numer_id) {
                $token = $generalSetting->sa_access_token ?: $generalSetting->access_token;
            } else {
                $token = $generalSetting->access_token ?: $generalSetting->sa_access_token;
            }
        }

        return [
            'phone_number_id' => $phoneNumberId,
            'token' => $token,
        ];
    }
}
