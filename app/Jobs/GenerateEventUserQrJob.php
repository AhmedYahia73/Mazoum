<?php

namespace App\Jobs;

use App\Models\EventUsers;
use App\Services\QrCodeGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateEventUserQrJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public int $eventUserId
    ) {
    }

    /**
     * تشغيل المهمة في الخلفية سواء كان Queue Driver مضبوطاً على sync أو database/redis
     */
    public static function dispatchInBackground(int $eventUserId): void
    {
        if (config('queue.default') === 'sync') {
            self::dispatchAfterResponse($eventUserId);
            return;
        }

        self::dispatch($eventUserId);
    }

    public function handle(QrCodeGeneratorService $qrService): void
    {
        try {
            $userEvent = EventUsers::with('event')->find($this->eventUserId);

            if (!$userEvent) {
                Log::warning("GenerateEventUserQrJob: EventUser {$this->eventUserId} not found.");
                return;
            }

            $qrRecord = $qrService->generateForEventUser($userEvent, $userEvent->event);

            if ($qrRecord) {
                Log::info("GenerateEventUserQrJob: QR generated successfully in background", [
                    'event_user_id' => $userEvent->id,
                    'event_id' => $userEvent->event_id,
                    'qr' => $qrRecord->qr,
                    'uu_id' => $qrRecord->uu_id,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error("GenerateEventUserQrJob failed for EventUser {$this->eventUserId}: " . $e->getMessage());
            throw $e;
        }
    }
}
