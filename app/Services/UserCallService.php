<?php

namespace App\Services;

use App\Events\UserCallEvent;
use App\Jobs\SendVoipPushJob;
use App\Models\Admin;
use App\Models\User;
use App\Models\UserCall;
use App\Services\Agora\AgoraService;
use App\Services\Agora\RtcTokenBuilder;
use App\Services\UserChat\UserChatFormatter;
use Illuminate\Support\Facades\DB;

class UserCallService
{
    public const TOKEN_TTL_SECONDS = 3600;
    public const RING_TIMEOUT_SECONDS = 60;

    protected $agoraService;
    protected $chatService;
    protected $firebaseService;

    public function __construct(
        AgoraService $agoraService,
        UserChatService $chatService,
        FirebaseNotificationService $firebaseService
    ) {
        $this->agoraService = $agoraService;
        $this->chatService = $chatService;
        $this->firebaseService = $firebaseService;
    }

    /**
     * Assign a collision-free 32-bit unsigned Agora UID per participant type.
     */
    public function resolveParticipantUid(array $identity): int
    {
        if ($identity['type'] === 'admin') {
            return 100000000 + (int) $identity['id'];
        }

        if ($identity['type'] === 'employee') {
            return 200000000 + (int) $identity['id'];
        }

        return (int) $identity['id'];
    }

    /**
     * Close stale ringing or expired calls safely so they don't block future calls.
     */
    public function closeStaleCallsForUser(int $userId): void
    {
        $staleRinging = UserCall::where('user_id', $userId)
            ->where('status', UserCall::STATUS_RINGING)
            ->where('started_at', '<=', now()->subSeconds(self::RING_TIMEOUT_SECONDS))
            ->get();

        foreach ($staleRinging as $call) {
            $updated = UserCall::where('id', $call->id)
                ->where('status', UserCall::STATUS_RINGING)
                ->update([
                    'status'     => UserCall::STATUS_MISSED,
                    'ended_at'   => now(),
                    'end_reason' => UserCall::STATUS_MISSED,
                ]);

            if ($updated === 1) {
                UserCallEvent::dispatch($call->user_id, UserCall::STATUS_MISSED, [
                    'channel_name' => $call->channel_name,
                ]);
                $this->dispatchStopRingingVoipPush($call, UserCall::STATUS_MISSED);
            }
        }

        $expiredCalls = UserCall::where('user_id', $userId)
            ->whereIn('status', [UserCall::STATUS_RINGING, UserCall::STATUS_ACCEPTED])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($expiredCalls as $call) {
            $wasRinging = $call->status === UserCall::STATUS_RINGING;
            $updated = UserCall::where('id', $call->id)
                ->whereIn('status', [UserCall::STATUS_RINGING, UserCall::STATUS_ACCEPTED])
                ->update([
                    'status'     => UserCall::STATUS_ENDED,
                    'ended_at'   => now(),
                    'end_reason' => UserCall::STATUS_ENDED,
                ]);

            if ($updated === 1) {
                UserCallEvent::dispatch($call->user_id, UserCall::STATUS_ENDED, [
                    'channel_name' => $call->channel_name,
                ]);
                if ($wasRinging) {
                    $this->dispatchStopRingingVoipPush($call, UserCall::STATUS_ENDED);
                }
            }
        }
    }

    /**
     * Start a new voice/video call session.
     * For customers, target user_id is always the authenticated user's ID.
     */
    public function startCall($actor, string $callType = 'voice', ?int $adminTargetUserId = null): array
    {
        $identity = UserChatFormatter::resolveActorIdentity($actor);

        if ($identity['is_admin_side']) {
            if (empty($adminTargetUserId)) {
                abort(422, 'user_id is required when initiating a call as admin/employee.');
            }
            if ($identity['role'] === 'employee' && !$this->chatService->employeeCanAccessUser($identity['id'], $adminTargetUserId)) {
                abort(403, 'غير مصرح لك بالاتصال بهذا المستخدم حيث أنه ليس ضمن الفعاليات المسندة إليك.');
            }
            $targetUserId = (int) $adminTargetUserId;
            $callerName = !empty($actor->name) ? $actor->name : 'الدعم الفني';
        } else {
            $targetUserId = (int) $identity['id'];
            $callerName = !empty($actor->name) ? $actor->name : 'عميل';
        }

        $this->closeStaleCallsForUser($targetUserId);

        $activeCallExists = UserCall::where('user_id', $targetUserId)
            ->whereIn('status', [UserCall::STATUS_RINGING, UserCall::STATUS_ACCEPTED])
            ->exists();

        if ($activeCallExists) {
            abort(409, 'المستخدم مشغول حالياً في مكالمة أخرى / User is currently busy in another call.');
        }

        $channelName = $this->generateUniqueChannelName($targetUserId);
        $callerUid = $this->resolveParticipantUid($identity);
        $token = $this->agoraService->generateToken($channelName, $callerUid, RtcTokenBuilder::RolePublisher, self::TOKEN_TTL_SECONDS);

        $now = now();
        UserCall::create([
            'user_id'      => $targetUserId,
            'caller_type'  => $identity['type'],
            'caller_id'    => $identity['id'],
            'channel_name' => $channelName,
            'call_type'    => $callType,
            'status'       => UserCall::STATUS_RINGING,
            'started_at'   => $now,
            'expires_at'   => $now->copy()->addSeconds(self::TOKEN_TTL_SECONDS),
        ]);

        UserCallEvent::dispatch($targetUserId, 'incoming', [
            'channel_name' => $channelName,
            'call_type'    => $callType,
            'caller_name'  => $callerName,
            'caller_type'  => $identity['type'],
        ]);

        if ($identity['is_admin_side']) {
            $this->sendIncomingCallNotification($targetUserId, $callType, $callerName, $channelName);
        }

        return [
            'app_id'       => $this->agoraService->getAppId(),
            'channel_name' => $channelName,
            'token'        => $token,
            'uid'          => $callerUid,
        ];
    }

    /**
     * Validate call ownership/state and issue Agora RTC token to join/accept a call.
     */
    public function acceptOrJoinCall($actor, string $channelName): array
    {
        $call = $this->findAuthorizedCall($actor, $channelName);

        if ($call->isExpired()) {
            $this->closeExpiredCall($call);
            abort(404, 'المكالمة منتهية الصلاحية / Call has expired.');
        }

        if ($call->isClosed()) {
            abort(404, 'انتهت هذه المكالمة بالفعل / Call is no longer active.');
        }

        $identity = UserChatFormatter::resolveActorIdentity($actor);
        $uid = $this->resolveParticipantUid($identity);
        $token = $this->agoraService->generateToken($call->channel_name, $uid, RtcTokenBuilder::RolePublisher, self::TOKEN_TTL_SECONDS);

        $transitioned = DB::transaction(function () use ($call) {
            return UserCall::where('id', $call->id)
                ->where('status', UserCall::STATUS_RINGING)
                ->update([
                    'status'      => UserCall::STATUS_ACCEPTED,
                    'accepted_at' => now(),
                ]);
        });

        if ($transitioned === 1) {
            UserCallEvent::dispatch($call->user_id, 'accepted', [
                'channel_name' => $call->channel_name,
                'call_type'    => $call->call_type,
            ]);
        }

        return [
            'app_id'       => $this->agoraService->getAppId(),
            'channel_name' => $call->channel_name,
            'token'        => $token,
            'uid'          => $uid,
        ];
    }

    /**
     * Idempotently end, reject, cancel, or mark a call as missed/busy.
     * Broadcasts the terminal event at most once per call.
     */
    public function endCall($actor, string $channelName, string $reason = UserCall::STATUS_ENDED): array
    {
        $call = $this->findAuthorizedCall($actor, $channelName);
        $identity = UserChatFormatter::resolveActorIdentity($actor);
        $wasRinging = $call->status === UserCall::STATUS_RINGING;

        $transitioned = DB::transaction(function () use ($call, $reason, $identity) {
            return UserCall::where('id', $call->id)
                ->whereIn('status', [UserCall::STATUS_RINGING, UserCall::STATUS_ACCEPTED])
                ->update([
                    'status'        => $reason,
                    'ended_at'      => now(),
                    'ended_by_type' => $identity['type'],
                    'ended_by_id'   => $identity['id'],
                    'end_reason'    => $reason,
                ]);
        });

        if ($transitioned === 1) {
            UserCallEvent::dispatch($call->user_id, $reason, [
                'channel_name' => $call->channel_name,
            ]);

            $endedByCustomer = !$identity['is_admin_side']
                && in_array($reason, [UserCall::STATUS_REJECTED, UserCall::STATUS_ENDED], true);

            if ($wasRinging && !$endedByCustomer) {
                $stopAction = in_array($reason, [
                    UserCall::STATUS_CANCELLED,
                    UserCall::STATUS_MISSED,
                    UserCall::STATUS_ENDED,
                ], true) ? $reason : UserCall::STATUS_CANCELLED;

                $callerName = $identity['is_admin_side'] && !empty($actor->name)
                    ? $actor->name
                    : null;

                $this->dispatchStopRingingVoipPush($call, $stopAction, $callerName);
            }
        }

        $call->refresh();

        return [
            'channel_name' => $call->channel_name,
            'status'       => $call->status,
        ];
    }

    /**
     * Locate a call by channel_name and enforce ownership/employee permission.
     */
    protected function findAuthorizedCall($actor, string $channelName): UserCall
    {
        $call = UserCall::where('channel_name', $channelName)->first();
        if (!$call) {
            abort(404, 'المكالمة غير موجودة / Call not found.');
        }

        $identity = UserChatFormatter::resolveActorIdentity($actor);

        if ($identity['is_admin_side']) {
            if ($identity['role'] === 'employee' && !$this->chatService->employeeCanAccessUser($identity['id'], $call->user_id)) {
                abort(403, 'غير مصرح لك بالوصول لهذه المكالمة / Forbidden.');
            }
        } elseif ((int) $call->user_id !== (int) $identity['id']) {
            abort(403, 'غير مصرح لك بالوصول لهذه المكالمة / Forbidden.');
        }

        return $call;
    }

    /**
     * Close an expired call and emit ended once.
     */
    protected function closeExpiredCall(UserCall $call): void
    {
        $wasRinging = $call->status === UserCall::STATUS_RINGING;

        $updated = UserCall::where('id', $call->id)
            ->whereIn('status', [UserCall::STATUS_RINGING, UserCall::STATUS_ACCEPTED])
            ->update([
                'status'     => UserCall::STATUS_ENDED,
                'ended_at'   => now(),
                'end_reason' => UserCall::STATUS_ENDED,
            ]);

        if ($updated === 1) {
            UserCallEvent::dispatch($call->user_id, UserCall::STATUS_ENDED, [
                'channel_name' => $call->channel_name,
            ]);
            if ($wasRinging) {
                $this->dispatchStopRingingVoipPush($call, UserCall::STATUS_ENDED);
            }
        }
    }

    /**
     * Generate a guaranteed unique Agora channel name.
     */
    protected function generateUniqueChannelName(int $userId): string
    {
        do {
            $channelName = $this->agoraService->generateChannelName($userId);
        } while (UserCall::where('channel_name', $channelName)->exists());

        return $channelName;
    }

    /**
     * Route incoming call push per device:
     * - iOS with voip_token: send APNs VoIP push only (never send FCM you_have_call).
     * - iOS without voip_token or Android: keep sending FCM you_have_call.
     */
    protected function sendIncomingCallNotification(int $targetUserId, string $callType, string $callerName, string $channelName): void
    {
        $user = User::select(['id', 'device_token', 'voip_token'])->find($targetUserId);
        if (!$user) {
            return;
        }

        if (!empty($user->voip_token)) {
            SendVoipPushJob::dispatch(
                $user->id,
                $user->voip_token,
                'incoming',
                $channelName,
                $callerName,
                $callType
            );
            return;
        }

        if (empty($user->device_token)) {
            return;
        }

        $this->firebaseService->sendDataOnlyToToken(
            $user->device_token,
            [
                'key'          => 'you_have_call',
                'channel_name' => $channelName,
                'call_type'    => $callType,
                'caller_name'  => $callerName,
                'deep_link'    => FirebaseNotificationService::buildDeepLink('support_call', $channelName),
            ],
            [
                'priority' => 'high',
                'ttl'      => '60s',
            ]
        );
    }

    /**
     * Dispatch a stop-ringing VoIP push when an admin-initiated call stops ringing before answer.
     */
    protected function dispatchStopRingingVoipPush(UserCall $call, string $action, ?string $callerName = null): void
    {
        if (!in_array($call->caller_type, ['admin', 'employee'], true)) {
            return;
        }

        $user = User::select(['id', 'voip_token'])->find($call->user_id);
        if (!$user || empty($user->voip_token)) {
            return;
        }

        $resolvedCallerName = $callerName ?: $this->resolveCallerName($call);

        SendVoipPushJob::dispatch(
            $user->id,
            $user->voip_token,
            $action,
            $call->channel_name,
            $resolvedCallerName,
            $call->call_type ?: 'voice'
        );
    }

    /**
     * Resolve caller display name for a call record.
     */
    protected function resolveCallerName(UserCall $call): string
    {
        if ($call->caller_type === 'admin' && $call->caller_id) {
            $name = Admin::where('id', $call->caller_id)->value('name');
            if (!empty($name)) {
                return (string) $name;
            }
        } elseif ($call->caller_type === 'employee' && $call->caller_id) {
            $name = User::where('id', $call->caller_id)->value('name');
            if (!empty($name)) {
                return (string) $name;
            }
        }

        return 'الدعم الفني';
    }
}
