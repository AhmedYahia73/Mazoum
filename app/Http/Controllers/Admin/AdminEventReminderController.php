<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Events;
use App\Models\EventUsers;
use App\Services\EventReminderService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class AdminEventReminderController extends Controller
{
    /**
     * Schedule (when reminder_at is provided) or immediately send reminders
     * to an explicit list of event_users IDs.
     * Automatically skips any user who was already reminded by ANY method.
     */
    public function send(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'event_users'   => 'required|array|min:1',
            'event_users.*' => 'required|integer|exists:event_users,id',
            'reminder_at'   => 'nullable|date',
            'template_name' => 'nullable|in:car_msg3_,reminder',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors(),
            ], 400);
        }

        $ids = array_values(array_unique(array_map('intval', $request->input('event_users'))));
        $templateName = $request->filled('template_name')
            ? (string) $request->input('template_name')
            : 'car_msg3_';

        $users = EventUsers::whereIn('id', $ids)->get();

        $skippedIds = [];
        $eligible = collect();

        foreach ($users as $user) {
            if (EventReminderService::hasBeenReminded($user)) {
                $skippedIds[] = $user->id;
            } else {
                $eligible->push($user);
            }
        }

        // Scheduled mode: save reminder_at on eligible event_users so cron sends at that exact datetime
        if ($request->filled('reminder_at')) {
            $reminderAt = Carbon::parse($request->input('reminder_at'))
                ->setTimezone(config('app.timezone'))
                ->format('Y-m-d H:i:s');

            $eligibleIds = $eligible->pluck('id')->all();
            $scheduledCount = 0;

            if (!empty($eligibleIds)) {
                $scheduledCount = EventUsers::whereIn('id', $eligibleIds)
                    ->update([
                        'remeber_at'        => $reminderAt,
                        'reminder_template' => $templateName,
                    ]);

                foreach ($eligibleIds as $uid) {
                    Cache::forget('remind_scheduled_attempted_' . $uid . '_' . $reminderAt);
                }
            }

            return response()->json([
                'status'          => true,
                'mode'            => 'scheduled',
                'message'         => 'تم جدولة التذكير بنجاح وسيتم الإرسال في الموعد المحدد',
                'reminder_at'     => $reminderAt,
                'template_name'   => $templateName,
                'requested_count' => count($ids),
                'scheduled_count' => $scheduledCount,
                'skipped_count'   => count($skippedIds),
                'skipped_ids'     => $skippedIds,
            ], 200);
        }

        $totalAccepted = 0;
        $totalFailed = 0;
        $totalSkipped = count($skippedIds);

        if ($eligible->isNotEmpty()) {
            $grouped = $eligible->groupBy('event_id');
            $events = Events::withoutGlobalScopes()
                ->whereIn('id', $grouped->keys())
                ->get()
                ->keyBy('id');

            foreach ($grouped as $eventId => $eventUsers) {
                $event = $events->get($eventId);
                if (!$event) {
                    $totalFailed += $eventUsers->count();
                    continue;
                }

                $stats = EventReminderService::sendRemindersForEvent(
                    $event,
                    $eventUsers,
                    0,
                    0,
                    'AdminEventReminderApi',
                    null,
                    $templateName
                );

                $totalAccepted += $stats['accepted'];
                $totalFailed   += $stats['failed'];
                $totalSkipped  += $stats['skipped'] ?? 0;
            }
        }

        return response()->json([
            'status'          => true,
            'mode'            => 'immediate',
            'message'         => 'تمت معالجة إرسال التذكيرات بنجاح',
            'requested_count' => count($ids),
            'sent_count'      => $totalAccepted,
            'failed_count'    => $totalFailed,
            'skipped_count'   => $totalSkipped,
            'skipped_ids'     => $skippedIds,
        ], 200);
    }
}
