<?php

namespace App\Services\WhatsApp;

class EventUserStatusGuardService
{
    public const REMINDER_TEMPLATES = [
        'car_msg3_',
        'reminder',
    ];

    public const SECONDARY_TEMPLATES = [
        // Reminders
        'car_msg3_',
        'reminder',
        // Custom / secondary broadcast messages
        'custom_message',
        'image_message',
        'pdf_message2',
        'vide_message2',
        // Auto-replies & interactive follow-up messages
        'wedding___details',
        'send_congratulation_ar_new',
        'wedding_data_v3_ar',
        'wedding_data_v7_ar',
        'wedding_data_v9_ar',
        'wedding_data_v2_ar',
        'wedding_data_v5_ar',
        'wedding_data_v11_ar_',
        'wedding_data_v16_ar',
        'wedding_danewta_v10_ar_new',
        'qr_event_details_link',
        'reply__message',
        'price_quote',
        'car_msg2',
        'car_msg6',
    ];

    public const FINAL_USER_STATUSES = [
        'attend',
        'not-attend',
    ];

    private const DELIVERY_RANK = [
        'hold'      => 0,
        'sent'      => 1,
        'delivered' => 2,
        'read'      => 3,
    ];

    public static function isReminderTemplate(?string $templateName): bool
    {
        if ($templateName === null || trim($templateName) === '') {
            return false;
        }

        return in_array(trim($templateName), self::REMINDER_TEMPLATES, true);
    }

    public static function isSecondaryTemplate(?string $templateName): bool
    {
        if ($templateName === null || trim($templateName) === '') {
            return false;
        }

        $name = trim($templateName);

        if (in_array($name, self::SECONDARY_TEMPLATES, true)) {
            return true;
        }

        if (str_starts_with($name, 'flow_')) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether a Meta webhook delivery status for this template may update event_users.status.
     */
    public static function shouldUpdateEventUserFromWebhookStatus(?string $templateName): bool
    {
        if (self::isReminderTemplate($templateName) || self::isSecondaryTemplate($templateName)) {
            return false;
        }

        return true;
    }

    /**
     * Guard delivery status transitions so final user actions (attend/not-attend)
     * are never overwritten and delivery status never downgrades (e.g. read -> delivered/sent).
     */
    public static function canApplyDeliveryStatus(?string $currentStatus, string $incomingStatus): bool
    {
        if (in_array($currentStatus, self::FINAL_USER_STATUSES, true)) {
            return false;
        }

        if ($incomingStatus === 'failed') {
            return !in_array($currentStatus, ['delivered', 'read'], true);
        }

        if (!array_key_exists($incomingStatus, self::DELIVERY_RANK)) {
            return false;
        }

        $currentRank = self::DELIVERY_RANK[$currentStatus] ?? -1;
        $incomingRank = self::DELIVERY_RANK[$incomingStatus];

        return $incomingRank >= $currentRank;
    }
}
