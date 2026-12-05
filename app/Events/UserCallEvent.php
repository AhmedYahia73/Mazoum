<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class UserCallEvent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $userId;
    public $action;
    public $callData;

    /**
     * Create a new call event instance.
     *
     * @param int|string $userId The conversation user_id
     * @param string $action 'incoming' | 'accepted' | 'rejected' | 'ended' | 'missed' | 'busy' | 'cancelled'
     * @param array $callData
     */
    public function __construct($userId, string $action, array $callData = [])
    {
        $this->userId = (int) $userId;
        $this->action = $action;
        $this->callData = $callData;
    }

    /**
     * Broadcast exclusively to the authenticated user's private channel
     * and the support/admin channel.
     *
     * @return array
     */
    public function broadcastOn()
    {
        $channels = [
            new PrivateChannel('user-chat.' . $this->userId),
            new Channel('user-chat.' . $this->userId),
        ];

        $isAdminIncoming = $this->action === 'incoming'
            && in_array($this->callData['caller_type'] ?? null, ['admin', 'employee'], true);

        if (!$isAdminIncoming) {
            $channels[] = new Channel('admin-user-chat');
        }

        return $channels;
    }

    /**
     * The event's broadcast name.
     *
     * @return string
     */
    public function broadcastAs()
    {
        return 'user_call_event';
    }

    /**
     * Build clean contract payload matching action state.
     *
     * @return array
     */
    public function broadcastWith(): array
    {
        $payload = [
            'action'       => $this->action,
            'user_id'      => $this->userId,
            'channel_name' => $this->callData['channel_name'] ?? null,
        ];

        if ($this->action === 'incoming') {
            $payload['call_type'] = $this->callData['call_type'] ?? 'voice';
            $payload['caller_name'] = $this->callData['caller_name'] ?? 'الدعم الفني';
            if (!empty($this->callData['caller_type'])) {
                $payload['caller_type'] = $this->callData['caller_type'];
            }
        } elseif ($this->action === 'accepted') {
            $payload['call_type'] = $this->callData['call_type'] ?? 'voice';
        }

        Log::info('📞 Broadcasting UserCallEvent:', $payload);

        return $payload;
    }
}
