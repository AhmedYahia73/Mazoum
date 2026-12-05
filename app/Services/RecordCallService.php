<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserChat;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class RecordCallService
{
    /**
     * Get paginated users (user_type = 'user') with their latest incoming message
     * ordered by unread incoming messages (newest first) then the rest.
     */
    public function getUsersWithLatestMessage(?string $search = null, int $perPage = 15): LengthAwarePaginator
    {
        $perPage = min(max($perPage, 1), 100);

        $chatStatsSub = UserChat::query()
            ->selectRaw('
                user_id,
                MAX(CASE WHEN is_admin_read = 0 THEN created_at ELSE NULL END) as unread_last_at,
                MAX(created_at) as last_user_msg_at,
                MAX(id) as latest_user_msg_id
            ')
            ->where('is_admin', false)
            ->where('deleted_for_admin', false)
            ->whereNull('deleted_for_everyone_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->groupBy('user_id');

        $query = User::query()
            ->where('users.user_type', 'user')
            ->leftJoinSub($chatStatsSub, 'chat_stats', function ($join) {
                $join->on('users.id', '=', 'chat_stats.user_id');
            })
            ->leftJoin('user_chats as latest_chat', 'latest_chat.id', '=', 'chat_stats.latest_user_msg_id')
            ->select([
                'users.id',
                'users.name',
                'users.mobile',
                'users.mobile_code',
                'latest_chat.msg as latest_msg',
                'latest_chat.message_type as latest_message_type',
                'latest_chat.image as latest_image',
                'latest_chat.voice as latest_voice',
                'latest_chat.location as latest_location',
                'latest_chat.contact as latest_contact',
                'latest_chat.pinned_at as latest_pinned_at',
                'latest_chat.is_admin_read as latest_is_admin_read',
            ]);

        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('users.name', 'like', "%{$search}%")
                  ->orWhere('users.mobile', 'like', "%{$search}%")
                  ->orWhere('users.mobile_code', 'like', "%{$search}%");
            });
        }

        $chatMediaHelper = new UserChat();

        return $query
            ->orderByRaw('CASE WHEN chat_stats.unread_last_at IS NOT NULL THEN 0 ELSE 1 END ASC')
            ->orderByDesc('chat_stats.unread_last_at')
            ->orderByDesc('chat_stats.last_user_msg_at')
            ->orderByDesc('users.id')
            ->paginate($perPage)
            ->through(function ($user) use ($chatMediaHelper) {
                return [
                    'id'           => (int) $user->id,
                    'name'         => $user->name,
                    'mobile'       => $user->mobile,
                    'mobile_code'  => $user->mobile_code,
                    'msg'          => $user->latest_msg,
                    'message_type' => $user->latest_message_type,
                    'image'        => $chatMediaHelper->resolveMediaUrl($user->latest_image),
                    'voice'        => $chatMediaHelper->resolveMediaUrl($user->latest_voice),
                    'location'     => $this->decodeJsonField($user->latest_location),
                    'contact'      => $this->decodeJsonField($user->latest_contact),
                    'pinned_at'    => $user->latest_pinned_at,
                    'is_read'      => is_null($user->latest_is_admin_read)
                        ? true
                        : (bool) $user->latest_is_admin_read,
                ];
            });
    }

    /**
     * Decode a JSON string column into an associative array, or return null.
     */
    private function decodeJsonField($value): ?array
    {
        if (is_null($value) || $value === '') {
            return null;
        }

        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }
}
