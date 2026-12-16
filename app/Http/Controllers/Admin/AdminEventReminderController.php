<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Events;
use App\Models\EventUsers;
use App\Services\EventReminderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminEventReminderController extends Controller
{
    /**
     * Send reminders to an explicit list of event_users IDs.
     * Automatically skips any user who was already reminded by ANY method.
     */
    public function send(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'event_users'   => 'required|array|min:1',
            'event_users.*' => 'required|integer|exists:event_users,id',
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
            'message'         => 'تمت معالجة إرسال التذكيرات بنجاح',
            'requested_count' => count($ids),
            'sent_count'      => $totalAccepted,
            'failed_count'    => $totalFailed,
            'skipped_count'   => $totalSkipped,
            'skipped_ids'     => $skippedIds,
        ], 200);
    }
}
