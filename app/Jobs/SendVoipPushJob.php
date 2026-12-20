<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ApnsVoipService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendVoipPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Initial attempt plus one retry for transient APNs 429/5xx errors.
     *
     * @var int
     */
    public $tries = 2;

    /**
     * Seconds to wait before retrying after a transient failure.
     *
     * @var int
     */
    public $backoff = 3;

    /**
     * Maximum execution time for this job.
     *
     * @var int
     */
    public $timeout = 15;

    public int $userId;
    public string $voipToken;
    public string $action;
    public string $channelName;
    public string $callerName;
    public string $callType;

    public function __construct(
        int $userId,
        string $voipToken,
        string $action,
        string $channelName,
        string $callerName = 'الدعم الفني',
        string $callType = 'voice'
    ) {
        $this->userId = $userId;
        $this->voipToken = $voipToken;
        $this->action = $action;
        $this->channelName = $channelName;
        $this->callerName = $callerName;
        $this->callType = $callType;
    }

    public function handle(ApnsVoipService $apnsService): void
    {
        if (!in_array($this->action, ApnsVoipService::ALLOWED_ACTIONS, true)) {
            return;
        }

        $result = $apnsService->sendCallPush(
            $this->voipToken,
            $this->action,
            $this->channelName,
            $this->callerName,
            $this->callType,
            $this->userId
        );

        if ($result['should_clear']) {
            User::where('id', $this->userId)
                ->where('voip_token', $this->voipToken)
                ->update(['voip_token' => null]);

            return;
        }

        if ($result['should_retry'] && $this->attempts() < $this->tries) {
            $this->release($this->backoff);
        }
    }
}
