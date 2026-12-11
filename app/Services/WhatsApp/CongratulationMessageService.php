<?php

namespace App\Services\WhatsApp;

use App\Models\Events;
use App\Models\EventUsers;
use App\Models\NewSetting;
use App\Models\Setting;
use App\Models\WattsChat as WattsChatModel;

class CongratulationMessageService
{
    /**
     * Resolve the effective timezone for an event from its country, falling back to app timezone.
     */
    public function resolveEventTimezone(?Events $event): string
    {
        $countryTimezone = $event?->country_data?->time_zone;

        if (!empty($countryTimezone) && in_array($countryTimezone, timezone_identifiers_list(), true)) {
            return $countryTimezone;
        }

        return config('app.timezone', 'Africa/Cairo');
    }

    /**
     * Send the scan/check-in congratulation message to an event guest.
     */
    public function send(EventUsers $item): void
    {
        $event = $item->event;

        if (!$event || !$event->congratulation_msg) {
            return;
        }

        $customerPhone = str_replace('+', '', (string) ($item->mobile ?? ''));

        if ($customerPhone === '') {
            return;
        }

        $timezone = $this->resolveEventTimezone($event);
        $param_1 = $event->name;
        $param_2 = now($timezone)->format('h:i A');

        if ($item->send_type === 'link') {
            $this->sendViaUltraMsg($customerPhone, $param_1, $param_2);
            return;
        }

        $this->sendViaMeta($item, $event, $customerPhone, $param_1, $param_2);
    }

    private function sendViaUltraMsg(string $customerPhone, ?string $param_1, string $param_2): void
    {
        $ultramsgToken = env('ULTRAMSG_TOKEN', '7ye6ifujyug0u46g');
        $instanceId = env('ULTRAMSG_INSTANCE_ID', 'instance109805');
        $client = new \UltraMsg\WhatsAppApi($ultramsgToken, $instanceId);

        $caption = "حياكـم الله ،،" . PHP_EOL .
            "*" . $param_1 . "*" . PHP_EOL .
            " اكتمل حفلنا بحضوركم نتمنى لكم ليلة ممتعة" . PHP_EOL .
            "* وقت الحضور " . $param_2 . "*";

        $client->sendChatMessage($customerPhone, $caption, 0, 'SDK');
    }

    private function sendViaMeta(
        EventUsers $item,
        Events $event,
        string $customerPhone,
        ?string $param_1,
        string $param_2
    ): void {
        $templateName = 'wedding_data_v10_ar_new';
        $language = 'ar';
        $whatsSettings = get_whats_setting($event);
        $phoneNumberId = $this->resolvePhoneNumberId($event->phone_setting_id)
            ?? ($whatsSettings['phone_numer_id'] ?? Setting::first()?->phone_numer_id);
        $accessToken = $whatsSettings['token'] ?? Setting::first()?->access_token;

        SendScanMsgArTemplate($templateName, $language, $param_1, $param_2, $phoneNumberId, $accessToken, $customerPhone);

        WattsChatModel::create([
            'phone'          => $customerPhone,
            'name'           => 'Admin',
            'message'        => $templateName,
            'is_sent_by_me'  => true,
            'message_id'     => 0,
            'from'           => 'Admin',
            'template_name'  => $templateName,
            'event_user_id'  => $item->id,
            'event_id'       => $event->id,
            'phone_numer_id' => $phoneNumberId,
        ]);
    }

    private function resolvePhoneNumberId($phoneSettingId)
    {
        $data = NewSetting::where('id', $phoneSettingId)->first();

        if (empty($data)) {
            return Setting::first()?->phone_numer_id ?? null;
        }

        return $data->phone_numer_id;
    }
}
