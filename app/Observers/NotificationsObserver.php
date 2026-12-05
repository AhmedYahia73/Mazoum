<?php

namespace App\Observers;

use App\Models\Notifications;
use App\Models\User;
use App\Services\FirebaseNotificationService;

class NotificationsObserver
{
    private FirebaseNotificationService $firebaseService;

    public function __construct(FirebaseNotificationService $firebaseService)
    {
        $this->firebaseService = $firebaseService;
    }

    /**
     * Handle the Notifications "created" event by sending an FCM push notification.
     */
    public function created(Notifications $notification): void
    {
        if (empty($notification->user_id)) {
            return;
        }

        $user = User::select(['id', 'device_token'])->find($notification->user_id);
        if (!$user || empty($user->device_token)) {
            return;
        }

        $title = (string) ($notification->ar_title ?? '');
        $body = (string) ($notification->ar_description ?? '');
        if ($title === '' && $body === '') {
            return;
        }

        $this->firebaseService->sendToToken($user->device_token, $title, $body, [
            'notification_id' => $notification->id,
            'type'            => $notification->type,
            'item_id'         => $notification->item_id,
            'url'             => $notification->url,
            'deep_link'       => FirebaseNotificationService::buildDeepLink(
                $notification->type,
                $notification->item_id,
                $notification->id
            ),
        ]);
    }
}
