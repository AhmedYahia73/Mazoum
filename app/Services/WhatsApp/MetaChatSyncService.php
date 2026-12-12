<?php

namespace App\Services\WhatsApp;

use App\Models\WattsChat;
use Carbon\Carbon;

class MetaChatSyncService
{
    private const STATUS_RANK = [
        'sent' => 1,
        'delivered' => 2,
        'read' => 3,
        'failed' => 4,
    ];

    /**
     * Sync Meta webhook `statuses` array into `watts_chats`.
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

                $record = WattsChat::create([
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
                    'meta_payload' => json_encode($statusItem, JSON_UNESCAPED_UNICODE),
                ]);
                continue;
            }

            $updateData = [
                'meta_payload' => json_encode($statusItem, JSON_UNESCAPED_UNICODE),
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
     * Format Arabic status label for API responses.
     */
    public static function statusLabelAr(?string $status, bool $isSentByMe): string
    {
        if (!$isSentByMe && ($status === null || $status === 'received')) {
            return 'رسالة واردة';
        }

        return match ($status) {
            'sent' => 'تم الإرسال (وصلت ميتا)',
            'delivered' => 'تم التسليم',
            'read' => 'تمت القراءة',
            'failed' => 'فشل الإرسال',
            default => 'غير محدد',
        };
    }
}
