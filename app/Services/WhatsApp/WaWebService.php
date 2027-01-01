<?php

namespace App\Services\WhatsApp;

use App\Models\WaWebChat;
use App\Models\WaWebMessage;
use App\Models\WaWebSession;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class WaWebService
{
    private static function baseUrl(): string
    {
        return rtrim((string) config('services.wa_web.url', 'http://127.0.0.1:3001'), '/');
    }

    private static function client()
    {
        return Http::withHeaders([
            'X-WA-SECRET' => (string) config('services.wa_web.secret', ''),
            'Accept' => 'application/json',
        ])->timeout(15);
    }

    public static function startSession(string $sessionKey, ?int $createdBy = null, ?string $phone = null): array
    {
        $session = WaWebSession::firstOrCreate(
            ['session_key' => $sessionKey],
            ['status' => 'connecting', 'created_by' => $createdBy]
        );

        $payload = $phone ? ['phone' => $phone] : [];
        $response = self::client()->timeout(25)->post(self::baseUrl() . "/sessions/{$sessionKey}/start", $payload);
        $body = $response->json() ?? [];

        if ($response->successful() && !empty($body['data'])) {
            $data = $body['data'];
            $session->update([
                'status' => $data['state'] ?? $session->status,
                'qr_code' => $data['qr_base64'] ?? $session->qr_code,
                'phone' => $data['phone'] ?? $session->phone,
                'name' => $data['name'] ?? $session->name,
            ]);
        }

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'session' => $session->fresh(),
            'data' => $body['data'] ?? $body,
        ];
    }

    public static function requestPairingCode(string $sessionKey, string $phone, ?int $createdBy = null): array
    {
        $session = WaWebSession::firstOrCreate(
            ['session_key' => $sessionKey],
            ['status' => 'connecting', 'created_by' => $createdBy]
        );

        $response = self::client()->timeout(25)->post(self::baseUrl() . "/sessions/{$sessionKey}/pairing-code", [
            'phone' => $phone,
        ]);
        $body = $response->json() ?? [];

        if ($response->successful() && !empty($body['data'])) {
            $data = $body['data'];
            $session->update([
                'status' => $data['state'] ?? $session->status,
                'phone' => $data['phone'] ?? $session->phone,
            ]);
        }

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'session' => $session->fresh(),
            'data' => $body['data'] ?? $body,
        ];
    }

    public static function getStatus(string $sessionKey): array
    {
        $session = WaWebSession::where('session_key', $sessionKey)->firstOrFail();
        $response = self::client()->get(self::baseUrl() . "/sessions/{$sessionKey}/status");
        $body = $response->json() ?? [];

        if ($response->successful() && !empty($body['data'])) {
            $data = $body['data'];
            $session->update([
                'status' => $data['state'] ?? $session->status,
                'qr_code' => $data['qr_base64'] ?? ($data['state'] === 'connected' ? null : $session->qr_code),
                'phone' => $data['phone'] ?? $session->phone,
                'name' => $data['name'] ?? $session->name,
                'last_connected_at' => ($data['state'] ?? null) === 'connected'
                    ? ($session->last_connected_at ?? Carbon::now())
                    : $session->last_connected_at,
            ]);
        }

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'session' => $session->fresh(),
            'data' => $body['data'] ?? $body,
        ];
    }

    public static function logout(string $sessionKey): array
    {
        $session = WaWebSession::where('session_key', $sessionKey)->firstOrFail();
        $response = self::client()->post(self::baseUrl() . "/sessions/{$sessionKey}/logout");

        $session->update([
            'status' => 'disconnected',
            'qr_code' => null,
        ]);

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $response->json(),
        ];
    }

    public static function deleteSession(string $sessionKey): array
    {
        $session = WaWebSession::where('session_key', $sessionKey)->first();
        if (!$session) {
            return [
                'status' => false,
                'http_code' => 404,
                'message' => 'Session not found',
            ];
        }

        $nodeLogoutOk = false;
        try {
            $response = self::client()->post(self::baseUrl() . "/sessions/{$sessionKey}/logout");
            $nodeLogoutOk = $response->successful();
        } catch (\Throwable $e) {
            $nodeLogoutOk = false;
        }

        $session->messages()->delete();
        $session->chats()->delete();
        $session->delete();

        return [
            'status' => true,
            'http_code' => 200,
            'message' => 'Session deleted successfully',
            'data' => [
                'session_key' => $sessionKey,
                'deleted' => true,
                'node_logout' => $nodeLogoutOk,
            ],
        ];
    }

    public static function getChats(string $sessionKey): array
    {
        $session = WaWebSession::where('session_key', $sessionKey)->firstOrFail();

        $unresolvedJids = WaWebChat::where('wa_web_session_id', $session->id)
            ->where(function ($q) {
                $q->whereNull('phone')->orWhereNull('name');
            })
            ->orderByDesc('last_message_at')
            ->pluck('jid')
            ->filter()
            ->values()
            ->all();

        $response = !empty($unresolvedJids)
            ? self::client()->timeout(30)->post(self::baseUrl() . "/sessions/{$sessionKey}/chats/resolve", [
                'jids' => $unresolvedJids,
            ])
            : self::client()->get(self::baseUrl() . "/sessions/{$sessionKey}/chats");
        $body = $response->json() ?? [];

        if ($response->successful() && !empty($body['data']) && is_array($body['data'])) {
            foreach ($body['data'] as $chatItem) {
                self::upsertChatRecord($session, $chatItem);
            }
        }

        $chats = WaWebChat::where('wa_web_session_id', $session->id)
            ->orderByDesc('last_message_at')
            ->get();

        return [
            'status' => true,
            'http_code' => 200,
            'data' => $chats,
        ];
    }

    public static function getMessages(string $sessionKey, string $jidOrPhone, int $limit = 50): array
    {
        $session = WaWebSession::where('session_key', $sessionKey)->firstOrFail();
        $jid = str_contains($jidOrPhone, '@')
            ? $jidOrPhone
            : preg_replace('/[^0-9]/', '', $jidOrPhone) . '@s.whatsapp.net';

        $response = self::client()->get(
            self::baseUrl() . "/sessions/{$sessionKey}/chats/" . urlencode($jid) . '/messages',
            ['limit' => $limit]
        );
        $body = $response->json() ?? [];

        if ($response->successful() && !empty($body['data']) && is_array($body['data'])) {
            foreach ($body['data'] as $msg) {
                self::persistMessage($session, $msg);
            }
        }

        $relatedJids = [$jid];
        $phone = self::extractPhoneFromJid($jid);
        if ($phone === null) {
            $chatRecord = WaWebChat::where('wa_web_session_id', $session->id)
                ->where('jid', $jid)
                ->first();
            $phone = $chatRecord ? $chatRecord->phone : null;
        }

        if (!empty($phone)) {
            $samePhoneJids = WaWebChat::where('wa_web_session_id', $session->id)
                ->where('phone', $phone)
                ->pluck('jid')
                ->all();
            $relatedJids = array_values(array_unique(array_merge(
                $relatedJids,
                ["{$phone}@s.whatsapp.net"],
                $samePhoneJids
            )));
        }

        $messages = WaWebMessage::where('wa_web_session_id', $session->id)
            ->whereIn('jid', $relatedJids)
            ->orderBy('message_timestamp', 'asc')
            ->orderBy('id', 'asc')
            ->limit($limit)
            ->get();

        // Opening a chat marks its unread_count as 0 across all linked JIDs for this contact
        WaWebChat::where('wa_web_session_id', $session->id)
            ->whereIn('jid', $relatedJids)
            ->where('unread_count', '>', 0)
            ->update(['unread_count' => 0]);

        $unreadMsgIds = $messages
            ->where('from_me', false)
            ->where('status', '!=', 'read')
            ->pluck('message_id')
            ->values()
            ->all();

        if (!empty($unreadMsgIds)) {
            try {
                self::client()->timeout(5)->post(self::baseUrl() . "/sessions/{$sessionKey}/messages/read", [
                    'jid' => $jid,
                    'message_ids' => array_slice($unreadMsgIds, -20),
                ]);
            } catch (\Throwable $e) {
                // Non-fatal if WhatsApp socket is temporarily offline
            }
        }

        return [
            'status' => true,
            'http_code' => 200,
            'jid' => $jid,
            'data' => $messages,
        ];
    }

    public static function sendMessage(string $sessionKey, array $payload): array
    {
        $session = WaWebSession::where('session_key', $sessionKey)->firstOrFail();
        $response = self::client()->post(self::baseUrl() . "/sessions/{$sessionKey}/messages/send", $payload);
        $body = $response->json() ?? [];

        if ($response->successful() && !empty($body['data'])) {
            self::persistMessage($session, $body['data']);
        }

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $body['data'] ?? $body,
        ];
    }

    public static function createCallLink(string $sessionKey, array $payload): array
    {
        $session = WaWebSession::where('session_key', $sessionKey)->firstOrFail();
        $response = self::client()->timeout(30)->post(self::baseUrl() . "/sessions/{$sessionKey}/calls/link", $payload);
        $body = $response->json() ?? [];

        if ($response->successful() && !empty($body['data']['message']) && is_array($body['data']['message'])) {
            self::persistMessage($session, $body['data']['message']);
        }

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $body['data'] ?? $body,
        ];
    }

    public static function rejectCall(string $sessionKey, string $callId, string $callFrom): array
    {
        WaWebSession::where('session_key', $sessionKey)->firstOrFail();
        $response = self::client()->post(self::baseUrl() . "/sessions/{$sessionKey}/calls/reject", [
            'call_id' => $callId,
            'call_from' => $callFrom,
        ]);

        return [
            'status' => $response->successful(),
            'http_code' => $response->status(),
            'data' => $response->json(),
        ];
    }

    public static function handleWebhook(string $sessionKey, string $event, array $payload): void
    {
        $session = WaWebSession::firstOrCreate(['session_key' => $sessionKey]);

        if ($event === 'qr') {
            $session->update([
                'status' => 'qr_ready',
                'qr_code' => $payload['qr_base64'] ?? $session->qr_code,
            ]);
        } elseif ($event === 'connection.update') {
            $state = $payload['state'] ?? $session->status;
            $session->update([
                'status' => $state,
                'qr_code' => $state === 'connected' ? null : $session->qr_code,
                'phone' => $payload['phone'] ?? $session->phone,
                'name' => $payload['name'] ?? $session->name,
                'last_connected_at' => $state === 'connected' ? Carbon::now() : $session->last_connected_at,
            ]);
        } elseif ($event === 'chats.upsert' && !empty($payload['chats'])) {
            foreach ($payload['chats'] as $chatItem) {
                self::upsertChatRecord($session, $chatItem);
            }
        } elseif ($event === 'messages.upsert' && !empty($payload['messages'])) {
            foreach ($payload['messages'] as $msg) {
                self::persistMessage($session, $msg);
            }
        } elseif ($event === 'messages.update' && !empty($payload['updates'])) {
            foreach ($payload['updates'] as $upd) {
                if (empty($upd['message_id']) || empty($upd['status'])) {
                    continue;
                }
                WaWebMessage::where('wa_web_session_id', $session->id)
                    ->where('message_id', $upd['message_id'])
                    ->update(['status' => $upd['status']]);
            }
        }
    }

    private static function extractPhoneFromJid(string $jid): ?string
    {
        if (str_ends_with($jid, '@s.whatsapp.net') || str_ends_with($jid, '@c.us')) {
            $user = explode(':', explode('@', $jid)[0])[0];
            $digits = preg_replace('/[^0-9]/', '', $user);
            return $digits !== '' ? $digits : null;
        }
        return null;
    }

    private static function isPlaceholderValue(?string $value, string $jid): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        $jidUser = explode(':', explode('@', $jid)[0])[0];
        return $value === $jidUser;
    }

    private static function upsertChatRecord(WaWebSession $session, array $chatItem): void
    {
        if (empty($chatItem['jid'])) {
            return;
        }

        $jid = $chatItem['jid'];
        $chat = WaWebChat::firstOrNew([
            'wa_web_session_id' => $session->id,
            'jid' => $jid,
        ]);

        $incomingPhone = !empty($chatItem['phone']) ? (string) $chatItem['phone'] : self::extractPhoneFromJid($jid);
        if (!str_ends_with($jid, '@s.whatsapp.net') && !str_ends_with($jid, '@c.us') && self::isPlaceholderValue($incomingPhone, $jid)) {
            $incomingPhone = null;
        }

        $existingPhone = $chat->phone;
        if (!str_ends_with($jid, '@s.whatsapp.net') && !str_ends_with($jid, '@c.us') && self::isPlaceholderValue($existingPhone, $jid)) {
            $existingPhone = null;
        }

        $incomingName = !empty($chatItem['name']) ? (string) $chatItem['name'] : null;
        if (self::isPlaceholderValue($incomingName, $jid)) {
            $incomingName = null;
        }

        $existingName = $chat->name;
        if (self::isPlaceholderValue($existingName, $jid)) {
            $existingName = null;
        }

        $chat->phone = $incomingPhone ?? $existingPhone;
        $chat->name = $incomingName ?? $existingName;
        $chat->unread_count = (int) ($chatItem['unread_count'] ?? $chat->unread_count ?? 0);
        $chat->last_message = $chatItem['last_message'] ?? $chat->last_message;
        $chat->last_message_at = !empty($chatItem['last_message_at'])
            ? Carbon::createFromTimestamp((int) $chatItem['last_message_at'])
            : $chat->last_message_at;
        $chat->save();
    }

    private static function persistMessage(WaWebSession $session, array $msg): void
    {
        $jid = $msg['jid'] ?? null;
        $messageId = $msg['message_id'] ?? null;
        if (empty($jid) || empty($messageId)) {
            return;
        }

        $timestamp = !empty($msg['timestamp'])
            ? Carbon::createFromTimestamp((int) $msg['timestamp'])
            : Carbon::now();

        $directPhone = self::extractPhoneFromJid($jid);
        $senderPhone = !empty($msg['sender_phone']) ? (string) $msg['sender_phone'] : $directPhone;
        if (!str_ends_with($jid, '@s.whatsapp.net') && !str_ends_with($jid, '@c.us') && self::isPlaceholderValue($senderPhone, $jid)) {
            $senderPhone = null;
        }

        $chatName = !empty($msg['chat_name']) && !self::isPlaceholderValue((string) $msg['chat_name'], $jid)
            ? (string) $msg['chat_name']
            : null;

        $chat = WaWebChat::firstOrCreate(
            ['wa_web_session_id' => $session->id, 'jid' => $jid],
            ['phone' => $directPhone ?? (empty($msg['from_me']) ? $senderPhone : null), 'name' => $chatName]
        );

        $chatUpdates = [
            'last_message' => $msg['body'] ?? $chat->last_message,
            'last_message_at' => $timestamp,
        ];

        if (!str_ends_with($jid, '@s.whatsapp.net') && !str_ends_with($jid, '@c.us') && self::isPlaceholderValue($chat->phone, $jid)) {
            $chatUpdates['phone'] = $senderPhone && empty($msg['from_me']) && !str_ends_with($jid, '@g.us') ? $senderPhone : null;
        } elseif ($chat->phone === null && $directPhone !== null) {
            $chatUpdates['phone'] = $directPhone;
        }

        if (self::isPlaceholderValue($chat->name, $jid)) {
            $chatUpdates['name'] = $chatName;
        }

        $chat->update($chatUpdates);

        if (!empty($msg['from_me'])) {
            $chat->update(['unread_count' => 0]);
            if (!empty($chat->phone)) {
                WaWebChat::where('wa_web_session_id', $session->id)
                    ->where('phone', $chat->phone)
                    ->where('id', '!=', $chat->id)
                    ->update(['unread_count' => 0]);
            }
        }

        $existingMessage = WaWebMessage::where('wa_web_session_id', $session->id)
            ->where('message_id', $messageId)
            ->first();

        $mediaUrl = $msg['media_url'] ?? null;
        if (empty($mediaUrl) && !empty($msg['media_path'])) {
            $mediaUrl = asset($msg['media_path']);
        } elseif (empty($mediaUrl) && !empty($msg['media_base64'])) {
            $ext = preg_replace('/[^a-zA-Z0-9]/', '', (string) ($msg['media_ext'] ?? 'bin')) ?: 'bin';
            $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $messageId) ?: uniqid('wa_', true);
            $fileName = "wa_{$safeId}.{$ext}";
            $targetDir = public_path('uploads/wa_web');
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }
            $decoded = base64_decode((string) $msg['media_base64'], true);
            if ($decoded !== false) {
                file_put_contents($targetDir . DIRECTORY_SEPARATOR . $fileName, $decoded);
                $mediaUrl = asset('uploads/wa_web/' . $fileName);
            }
        }
        if (empty($mediaUrl) && $existingMessage && !empty($existingMessage->media_url)) {
            $mediaUrl = $existingMessage->media_url;
        }

        WaWebMessage::updateOrCreate(
            ['wa_web_session_id' => $session->id, 'message_id' => $messageId],
            [
                'wa_web_chat_id' => $chat->id,
                'jid' => $jid,
                'from_me' => (bool) ($msg['from_me'] ?? false),
                'sender_phone' => $senderPhone,
                'message_type' => $msg['message_type'] ?? 'text',
                'body' => $msg['body'] ?? '',
                'media_url' => $mediaUrl,
                'status' => $msg['status'] ?? 'received',
                'message_timestamp' => $timestamp,
                'raw_payload' => json_encode($msg, JSON_UNESCAPED_UNICODE),
            ]
        );
    }
}
