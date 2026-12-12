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

    public static function startSession(string $sessionKey, ?int $createdBy = null): array
    {
        $session = WaWebSession::firstOrCreate(
            ['session_key' => $sessionKey],
            ['status' => 'connecting', 'created_by' => $createdBy]
        );

        $response = self::client()->post(self::baseUrl() . "/sessions/{$sessionKey}/start");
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

    public static function getChats(string $sessionKey): array
    {
        $session = WaWebSession::where('session_key', $sessionKey)->firstOrFail();
        $response = self::client()->get(self::baseUrl() . "/sessions/{$sessionKey}/chats");
        $body = $response->json() ?? [];

        if ($response->successful() && !empty($body['data']) && is_array($body['data'])) {
            foreach ($body['data'] as $chatItem) {
                if (empty($chatItem['jid'])) {
                    continue;
                }
                WaWebChat::updateOrCreate(
                    ['wa_web_session_id' => $session->id, 'jid' => $chatItem['jid']],
                    [
                        'phone' => $chatItem['phone'] ?? explode('@', $chatItem['jid'])[0],
                        'name' => $chatItem['name'] ?? null,
                        'unread_count' => (int) ($chatItem['unread_count'] ?? 0),
                        'last_message' => $chatItem['last_message'] ?? null,
                        'last_message_at' => !empty($chatItem['last_message_at'])
                            ? Carbon::createFromTimestamp((int) $chatItem['last_message_at'])
                            : null,
                    ]
                );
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

        $messages = WaWebMessage::where('wa_web_session_id', $session->id)
            ->where('jid', $jid)
            ->orderBy('message_timestamp', 'asc')
            ->limit($limit)
            ->get();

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
                if (empty($chatItem['jid'])) {
                    continue;
                }
                WaWebChat::updateOrCreate(
                    ['wa_web_session_id' => $session->id, 'jid' => $chatItem['jid']],
                    [
                        'phone' => $chatItem['phone'] ?? explode('@', $chatItem['jid'])[0],
                        'name' => $chatItem['name'] ?? null,
                        'unread_count' => (int) ($chatItem['unread_count'] ?? 0),
                        'last_message' => $chatItem['last_message'] ?? null,
                        'last_message_at' => !empty($chatItem['last_message_at'])
                            ? Carbon::createFromTimestamp((int) $chatItem['last_message_at'])
                            : null,
                    ]
                );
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

        $chat = WaWebChat::firstOrCreate(
            ['wa_web_session_id' => $session->id, 'jid' => $jid],
            ['phone' => explode('@', $jid)[0], 'name' => explode('@', $jid)[0]]
        );

        $chat->update([
            'last_message' => $msg['body'] ?? $chat->last_message,
            'last_message_at' => $timestamp,
        ]);

        WaWebMessage::updateOrCreate(
            ['wa_web_session_id' => $session->id, 'message_id' => $messageId],
            [
                'wa_web_chat_id' => $chat->id,
                'jid' => $jid,
                'from_me' => (bool) ($msg['from_me'] ?? false),
                'sender_phone' => $msg['sender_phone'] ?? explode('@', $jid)[0],
                'message_type' => $msg['message_type'] ?? 'text',
                'body' => $msg['body'] ?? '',
                'media_url' => $msg['media_url'] ?? null,
                'status' => $msg['status'] ?? 'received',
                'message_timestamp' => $timestamp,
                'raw_payload' => json_encode($msg, JSON_UNESCAPED_UNICODE),
            ]
        );
    }
}
