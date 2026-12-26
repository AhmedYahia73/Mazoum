<?php

namespace App\Services\WhatsApp;

use App\Models\WattsChat;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MetaChatSyncService
{
    private const STATUS_RANK = [
        'pending' => 0,
        'sent' => 1,
        'delivered' => 2,
        'read' => 3,
        'failed' => 4,
    ];

    /**
     * Sync Meta webhook `statuses` array into `watts_chats` while preserving existing metadata.
     */
    public static function syncStatusesFromWebhook(array $value): void
    {
        $statuses = $value['statuses'] ?? [];
        if (empty($statuses) || !is_array($statuses)) {
            return;
        }

        $phoneNumberId = data_get($value, 'metadata.phone_number_id');

        foreach ($statuses as $statusItem) {
            $messageId = $statusItem['id'] ?? null;
            $status = $statusItem['status'] ?? null;
            if (empty($messageId) || empty($status)) {
                continue;
            }

            $timestamp = !empty($statusItem['timestamp'])
                ? Carbon::createFromTimestamp((int) $statusItem['timestamp'])
                : Carbon::now();

            $recipientPhone = preg_replace('/[^0-9]/', '', (string) ($statusItem['recipient_id'] ?? ''));

            $errorCode = data_get($statusItem, 'errors.0.code');
            $errorTitle = data_get($statusItem, 'errors.0.title');
            $errorDetails = data_get($statusItem, 'errors.0.error_data.details')
                ?? data_get($statusItem, 'errors.0.message');
            $errorMessage = trim(implode(' - ', array_filter([$errorTitle, $errorDetails])));

            $record = WattsChat::where('message_id', $messageId)->first();

            if (!$record) {
                if (empty($recipientPhone)) {
                    continue;
                }

                WattsChat::create([
                    'phone' => $recipientPhone,
                    'message' => null,
                    'template_name' => null,
                    'is_sent_by_me' => true,
                    'message_id' => $messageId,
                    'phone_numer_id' => $phoneNumberId,
                    'status' => $status,
                    'message_type' => 'template',
                    'sent_at' => $status === 'sent' ? $timestamp : null,
                    'delivered_at' => $status === 'delivered' ? $timestamp : null,
                    'read_at' => $status === 'read' ? $timestamp : null,
                    'failed_at' => $status === 'failed' ? $timestamp : null,
                    'error_code' => $errorCode ? (string) $errorCode : null,
                    'error_message' => $errorMessage !== '' ? $errorMessage : null,
                    'meta_payload' => json_encode([
                        'last_status_webhook' => $statusItem,
                    ], JSON_UNESCAPED_UNICODE),
                ]);
                continue;
            }

            // Preserve existing payload keys (e.g. template_params) while updating status webhook
            $existingPayload = self::decodePayload($record->meta_payload) ?? [];
            $existingPayload['last_status_webhook'] = $statusItem;

            $updateData = [
                'meta_payload' => json_encode($existingPayload, JSON_UNESCAPED_UNICODE),
            ];

            if (empty($record->phone_numer_id) && !empty($phoneNumberId)) {
                $updateData['phone_numer_id'] = $phoneNumberId;
            }

            $currentRank = self::STATUS_RANK[$record->status] ?? 0;
            $newRank = self::STATUS_RANK[$status] ?? 0;
            if ($newRank >= $currentRank) {
                $updateData['status'] = $status;
            }

            if ($status === 'sent' && empty($record->sent_at)) {
                $updateData['sent_at'] = $timestamp;
            } elseif ($status === 'delivered' && empty($record->delivered_at)) {
                $updateData['delivered_at'] = $timestamp;
            } elseif ($status === 'read' && empty($record->read_at)) {
                $updateData['read_at'] = $timestamp;
            } elseif ($status === 'failed') {
                $updateData['failed_at'] = $timestamp;
                $updateData['error_code'] = $errorCode ? (string) $errorCode : $record->error_code;
                $updateData['error_message'] = $errorMessage !== '' ? $errorMessage : $record->error_message;
            }

            $record->update($updateData);
        }
    }

    /**
     * Resolve effective message status from status column + timestamp columns.
     */
    public static function resolveEffectiveStatus(WattsChat $msg): string
    {
        if (!$msg->is_sent_by_me) {
            return 'received';
        }

        if (!empty($msg->failed_at) || $msg->status === 'failed') {
            return 'failed';
        }

        if (!empty($msg->read_at) || $msg->status === 'read') {
            return 'read';
        }

        if (!empty($msg->delivered_at) || $msg->status === 'delivered') {
            return 'delivered';
        }

        if (!empty($msg->sent_at) || $msg->status === 'sent') {
            return 'sent';
        }

        return 'pending';
    }

    /**
     * Map status to WhatsApp tick indicator.
     * Possible values: none | clock | single | double_gray | double_blue | error
     */
    public static function ticksForStatus(string $status, bool $isSentByMe): string
    {
        if (!$isSentByMe) {
            return 'none';
        }

        return match ($status) {
            'sent' => 'single',
            'delivered' => 'double_gray',
            'read' => 'double_blue',
            'failed' => 'error',
            default => 'clock',
        };
    }

    /**
     * Format Arabic status label for API responses.
     */
    public static function statusLabelAr(?string $status, bool $isSentByMe): string
    {
        if (!$isSentByMe) {
            return 'رسالة واردة';
        }

        return match ($status) {
            'sent' => 'تم الإرسال',
            'delivered' => 'تم التسليم',
            'read' => 'تمت القراءة',
            'failed' => 'فشل الإرسال',
            'pending' => 'قيد الإرسال',
            default => 'غير محدد',
        };
    }

    /**
     * Format a WattsChat record into a rich WhatsApp-like API message object.
     */
    public static function formatMessage(
        WattsChat $msg,
        array $templatesMap = [],
        ?MetaTemplateResolverService $templateResolver = null
    ): array {
        $isSentByMe = (bool) $msg->is_sent_by_me;
        $payload = self::decodePayload($msg->meta_payload);
        $messageType = $msg->message_type ?: (!empty($msg->template_name) ? 'template' : 'text');
        $effectiveStatus = self::resolveEffectiveStatus($msg);

        $templateDetails = null;
        if ($messageType === 'template' || !empty($msg->template_name)) {
            $resolver = $templateResolver ?: new MetaTemplateResolverService();
            $templateDetails = $resolver->buildTemplateDetails($msg->template_name, $templatesMap, $payload);
        }

        $displayText = $msg->message;
        if ($templateDetails) {
            $displayText = $templateDetails['rendered_body']
                ?: $templateDetails['body']
                ?: $msg->message;
        }

        $displayTime = $msg->sent_at ?: $msg->created_at;

        return [
            'id' => $msg->id,
            'message_id' => $msg->message_id,
            'phone' => $msg->phone,
            'name' => $msg->name,
            'direction' => $isSentByMe ? 'outgoing' : 'incoming',
            'is_sent_by_me' => $isSentByMe,
            'message_type' => $messageType,
            'message' => $displayText,
            'raw_message' => $msg->message,
            'template_name' => $msg->template_name,
            'template_details' => $templateDetails,
            'status' => $effectiveStatus,
            'status_ar' => self::statusLabelAr($effectiveStatus, $isSentByMe),
            'ticks' => self::ticksForStatus($effectiveStatus, $isSentByMe),
            'is_sent' => in_array($effectiveStatus, ['sent', 'delivered', 'read'], true),
            'is_delivered' => in_array($effectiveStatus, ['delivered', 'read'], true),
            'is_read' => $effectiveStatus === 'read',
            'is_failed' => $effectiveStatus === 'failed',
            'sent_at' => $msg->sent_at?->toDateTimeString(),
            'delivered_at' => $msg->delivered_at?->toDateTimeString(),
            'read_at' => $msg->read_at?->toDateTimeString(),
            'failed_at' => $msg->failed_at?->toDateTimeString(),
            'time_formatted' => $displayTime?->format('h:i A'),
            'date_key' => $displayTime?->toDateString(),
            'error_code' => $msg->error_code,
            'error_message' => $msg->error_message,
            'event_id' => $msg->event_id,
            'event_user_id' => $msg->event_user_id,
            'phone_numer_id' => $msg->phone_numer_id,
            'meta_payload' => $payload,
            'created_at' => $msg->created_at?->toDateTimeString(),
            'updated_at' => $msg->updated_at?->toDateTimeString(),
        ];
    }

    /**
     * Build conversation summary counters for UI badges/stats.
     */
    public static function buildSummary(Collection $messages): array
    {
        return [
            'total' => $messages->count(),
            'incoming' => $messages->where('is_sent_by_me', false)->count(),
            'outgoing' => $messages->where('is_sent_by_me', true)->count(),
            'templates' => $messages->where('message_type', 'template')->count(),
            'sent' => $messages->where('is_sent_by_me', true)->where('status', 'sent')->count(),
            'delivered' => $messages->where('is_sent_by_me', true)->where('status', 'delivered')->count(),
            'read' => $messages->where('is_sent_by_me', true)->where('status', 'read')->count(),
            'failed' => $messages->where('is_sent_by_me', true)->where('status', 'failed')->count(),
            'pending' => $messages->where('is_sent_by_me', true)->where('status', 'pending')->count(),
        ];
    }

    private static function decodePayload(?string $raw): ?array
    {
        if (empty($raw)) {
            return null;
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
