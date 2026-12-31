<?php

namespace App\Services;

use App\Models\Events;
use App\Models\EventUsers;
use App\Models\NewSetting;
use App\Models\Setting;
use App\Models\WattsChat as WattsChatModel;
use App\Services\WhatsApp\WhatsAppMediaOptimizerService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EventReminderService
{
    /**
     * أسماء أيام الأسبوع بالعربية
     */
    private const ARABIC_DAYS = [
        'Sunday'    => 'الأحد',
        'Monday'    => 'الاثنين',
        'Tuesday'   => 'الثلاثاء',
        'Wednesday' => 'الأربعاء',
        'Thursday'  => 'الخميس',
        'Friday'    => 'الجمعة',
        'Saturday'  => 'السبت',
    ];

    /**
     * Unified deduplication check across ALL reminder methods
     * (events:remind-tomorrow, events:remind-scheduled, remember-users-to-event, API).
     */
    public static function hasBeenReminded(EventUsers $eventUser): bool
    {
        if ((int) $eventUser->remember === 1) {
            return true;
        }

        if (Cache::has('event_user_reminded_' . $eventUser->id)) {
            return true;
        }

        return WattsChatModel::where('event_user_id', $eventUser->id)
            ->whereIn('template_name', ['car_msg3_', 'reminder'])
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'failed');
            })
            ->exists();
    }

    /**
     * Check if the user previously hit Meta's temporary per-user marketing limit (131049)
     * on a reminder template so automatic senders do NOT retry later.
     * Note: remember stays 0 so the user still appears in "not reminded" report & API.
     */
    public static function isBlockedByMetaPolicy(EventUsers $eventUser): bool
    {
        return WattsChatModel::where('event_user_id', $eventUser->id)
            ->whereIn('template_name', ['car_msg3_', 'reminder'])
            ->where('error_code', '131049')
            ->exists();
    }

    /**
     * Check if the event's scheduled date/time (Africa/Cairo) has already passed.
     */
    public static function isEventPassed(Events $event): bool
    {
        if (empty($event->date)) {
            return false;
        }

        try {
            $dateTimeStr = !empty($event->time)
                ? trim($event->date) . ' ' . trim($event->time)
                : trim($event->date) . ' 23:59:59';

            return Carbon::parse($dateTimeStr, 'Africa/Cairo')->isPast();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function acquireReminderLock(int $eventUserId): bool
    {
        return Cache::add('event_user_reminded_' . $eventUserId, true, now()->addDays(7));
    }

    public static function releaseReminderLock(int $eventUserId): void
    {
        Cache::forget('event_user_reminded_' . $eventUserId);
    }

    /**
     * Build the query for event users eligible to receive a reminder
     * who have not yet been confirmed as reminded (remember is null or 0)
     * and have no non-failed reminder record in watts_chats.
     *
     * @param  int     $eventId
     * @param  string  $target  'all' | 'confirmed' | 'unconfirmed'
     * @return Builder
     */
    public static function eligibleForReminderQuery(int $eventId, string $target = 'all'): Builder
    {
        $query = EventUsers::where('event_id', $eventId)
            ->where(function ($q) {
                $q->whereNull('remember')->orWhere('remember', 0);
            })
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('watts_chats')
                    ->whereColumn('watts_chats.event_user_id', 'event_users.id')
                    ->whereIn('watts_chats.template_name', ['car_msg3_', 'reminder'])
                    ->where(function ($s) {
                        $s->whereNull('watts_chats.status')
                          ->orWhere('watts_chats.status', '!=', 'failed');
                    });
            });

        if ($target === 'confirmed') {
            return $query->where('accept_count', '>', 0);
        }

        if ($target === 'unconfirmed') {
            return $query->where('accept_count', 0)
                ->where('status', '!=', 'not-attend')
                ->where(function ($sub) {
                    $sub->where('is_new_sent', '!=', 0)
                        ->orWhere('status', '!=', 'hold')
                        ->orWhereNotNull('is_sent');
                });
        }

        // 'all': يشمل الطرفين (المؤكدين accept_count > 0 أو غير المؤكدين الذين أُرسلت لهم الدعوة ولم يعتذروا)
        return $query->where(function ($q) {
            $q->where('accept_count', '>', 0)
                ->orWhere(function ($sub) {
                    $sub->where('accept_count', 0)
                        ->where('status', '!=', 'not-attend')
                        ->where(function ($inner) {
                            $inner->where('is_new_sent', '!=', 0)
                                ->orWhere('status', '!=', 'hold')
                                ->orWhereNotNull('is_sent');
                        });
                });
        });
    }

    /**
     * Send reminder messages for a given event and collection of EventUsers.
     * For Meta Cloud API, remember is NOT set to 1 on HTTP 200; it is confirmed
     * asynchronously by the Meta Webhook upon actual delivery (delivered/read).
     *
     * @param  Events         $event
     * @param  Collection     $eventUsers
     * @param  int            $delayPerMsg
     * @param  int            $batchDelay
     * @param  string         $logPrefix
     * @param  callable|null  $outputCallback  function(string $level, string $message): void
     * @param  string         $templateName    'car_msg3_' (الافتراضي مع صورة وزر) أو 'reminder' (أداة مساعدة بدون صورة)
     * @return array{processed: int, accepted: int, failed: int}
     */
    public static function sendRemindersForEvent(
        Events $event,
        Collection $eventUsers,
        int $delayPerMsg = 2,
        int $batchDelay = 300,
        string $logPrefix = 'EventReminderService',
        ?callable $outputCallback = null,
        string $templateName = 'car_msg3_'
    ): array {
        $emit = function (string $level, string $message) use ($logPrefix, $outputCallback): void {
            Log::{$level}("{$logPrefix}: {$message}");
            if ($outputCallback) {
                $outputCallback($level, $message);
            }
        };

        if (self::isEventPassed($event)) {
            $emit('warning', "⏭️ تم تخطي إرسال تذكيرات الحدث ID: {$event->id} لأن موعد الحفلة ({$event->date} {$event->time}) قد انتهى بالفعل");
            return [
                'processed' => 0,
                'accepted'  => 0,
                'failed'    => 0,
                'skipped'   => $eventUsers->count(),
            ];
        }

        // تحديد اسم اليوم بالعربي
        $dayNameEnglish = Carbon::parse($event->date)->format('l');
        $dayNameArabic  = self::ARABIC_DAYS[$dayNameEnglish] ?? $dayNameEnglish;
        $dateWithDay    = $dayNameArabic . ' ' . $event->date;

        // تنسيق الوقت إلى نظام 12 ساعة مع AM / PM
        $formattedTime = $event->time;
        if (!empty($event->time)) {
            try {
                $formattedTime = Carbon::parse($event->time)->format('g:i A');
            } catch (\Throwable $e) {
                $formattedTime = $event->time;
            }
        }

        // إعداد بيانات الإرسال (مطابقة تماماً لـ remember_users_to_event)
        $whatsSetting   = get_whats_setting($event);
        $token          = $whatsSetting['token'];
        $phone_numer_id = self::getPhoneId($event->phone_setting_id, $whatsSetting['phone_numer_id'] ?? null);
        $url_image      = WhatsAppMediaOptimizerService::getOptimizedEventHeaderImage($event);
        $url_button     = '?q=' . ($event->lat ?? '0') . ',' . ($event->long ?? '0');
        $template_name  = $templateName;
        $language       = 'ar';

        Log::info("{$logPrefix}: إعدادات الإرسال للحدث ID: {$event->id}", [
            'template_name'    => $template_name,
            'phone_setting_id' => $event->phone_setting_id,
            'phone_numer_id'   => $phone_numer_id,
            'country_code'     => $event->country_code,
            'url_image'        => $url_image,
            'url_button'       => $url_button,
            'date_param'       => $dateWithDay,
            'time_param'       => $formattedTime,
        ]);

        $processedCount = 0;
        $acceptedCount  = 0;
        $failedCount    = 0;
        $skippedCount   = 0;
        $totalUsersInEvent = $eventUsers->count();

        foreach ($eventUsers as $eventUser) {
            if (self::isBlockedByMetaPolicy($eventUser)) {
                $skippedCount++;
                Log::info("{$logPrefix}: تخطي EventUser ID: {$eventUser->id} - تم حظر رسالة التذكير مؤقتاً سابقاً من سياسات ميتا (131049) ولن يُعاد الإرسال (يبقى remember = 0 في التقارير)");
                continue;
            }

            if (self::hasBeenReminded($eventUser) || !self::acquireReminderLock($eventUser->id)) {
                $skippedCount++;
                Log::info("{$logPrefix}: تخطي EventUser ID: {$eventUser->id} - تم إرسال تذكير له مسبقاً");
                continue;
            }

            $mobile = $eventUser->mobile;
            if (empty($mobile)) {
                self::releaseReminderLock($eventUser->id);
                Log::warning("{$logPrefix}: رقم موبايل فارغ - EventUser ID: {$eventUser->id}");
                continue;
            }

            $to       = str_replace('+', '', trim($mobile));
            $sendType = ($templateName === 'reminder' || $eventUser->send_type === 'meta') ? 'old_send' : 'new_send';
            $userPhoneNumberId = !empty($eventUser->new_seeting_id)
                ? self::getPhoneId($eventUser->new_seeting_id, $phone_numer_id)
                : $phone_numer_id;

            if ($sendType === 'old_send') {
                $sent = self::sendViaMeta(
                    $event,
                    $eventUser,
                    $to,
                    $template_name,
                    $language,
                    $url_image,
                    $formattedTime,
                    $dateWithDay,
                    $userPhoneNumberId,
                    $token,
                    $url_button,
                    $emit,
                    $phone_numer_id
                );
            } else {
                $sent = self::sendViaUltraMsg(
                    $event,
                    $eventUser,
                    $to,
                    $url_image,
                    $dateWithDay,
                    $formattedTime,
                    $emit
                );
            }

            if ($sent) {
                $acceptedCount++;
            } else {
                self::releaseReminderLock($eventUser->id);
                $failedCount++;
            }

            $processedCount++;

            // بعد كل 20 رسالة انتظر batchDelay (إلا لو كانت آخر رسالة في الحدث)
            if ($batchDelay > 0 && $processedCount % 20 === 0 && $processedCount < $totalUsersInEvent) {
                $emit('info', "⏳ تم إرسال {$processedCount} من {$totalUsersInEvent} رسالة - انتظار {$batchDelay} ثانية قبل الدفعة التالية...");
                sleep($batchDelay);
            } elseif ($delayPerMsg > 0 && $processedCount < $totalUsersInEvent) {
                sleep($delayPerMsg);
            }
        }

        $emit('info', "اكتمل إرسال الحدث ID: {$event->id} - إجمالي المعالج: {$processedCount} | مقبول/مرسل: {$acceptedCount} | فشل: {$failedCount} | تم تخطيه: {$skippedCount}");

        return [
            'processed' => $processedCount,
            'accepted'  => $acceptedCount,
            'failed'    => $failedCount,
            'skipped'   => $skippedCount,
        ];
    }

    /**
     * Send reminder via Meta Cloud API.
     * Saves message_id without setting remember = 1 (confirmed asynchronously by Webhook).
     */
    private static function sendViaMeta(
        Events $event,
        EventUsers $eventUser,
        string $to,
        string $templateName,
        string $language,
        string $urlImage,
        string $formattedTime,
        string $dateWithDay,
        $phoneNumberId,
        ?string $token,
        string $urlButton,
        callable $emit,
        $fallbackPhoneNumberId = null
    ): bool {
        try {
            if ($templateName === 'reminder') {
                $response = self::sendUtilityReminderTemplate(
                    $to,
                    $templateName,
                    $language,
                    $event->name,    // {{1}} اسم المناسبة
                    $formattedTime,  // {{2}} الوقت بنظام 12 ساعة AM / PM
                    $dateWithDay,    // {{3}} التاريخ + اليوم
                    $phoneNumberId,
                    $token
                );
            } else {
                $response = SendCarMsgTemplate(
                    $to,
                    $templateName,
                    $language,
                    $urlImage,
                    $event->name,    // {{1}} اسم المناسبة
                    $formattedTime,  // {{2}} الوقت بنظام 12 ساعة AM / PM
                    $dateWithDay,    // {{3}} التاريخ + اليوم
                    $phoneNumberId,
                    $token,
                    $urlButton
                );
            }

            $statusCode = $response ? $response->getStatusCode() : null;
            $bodyRaw    = $response ? (string) $response->getBody() : '';
            $bodyData   = json_decode($bodyRaw, true);

            // إذا كان القالب غير موجود على رقم المستخدم (132001) وكان للحدث رقم مختلف، أعد المحاولة برقم الحدث
            $errorCode = $bodyData['error']['code'] ?? null;
            if ($statusCode != 200
                && (int) $errorCode === 132001
                && !empty($fallbackPhoneNumberId)
                && (string) $fallbackPhoneNumberId !== (string) $phoneNumberId
            ) {
                $emit('warning', "⚠️ [{$eventUser->id}] القالب {$templateName} غير موجود على phone_numer_id={$phoneNumberId} (132001) - إعادة المحاولة برقم الحدث {$fallbackPhoneNumberId}");
                return self::sendViaMeta(
                    $event,
                    $eventUser,
                    $to,
                    $templateName,
                    $language,
                    $urlImage,
                    $formattedTime,
                    $dateWithDay,
                    $fallbackPhoneNumberId,
                    $token,
                    $urlButton,
                    $emit,
                    null
                );
            }

            if ($statusCode == 200) {
                $sentMessageId = $bodyData['messages'][0]['id'] ?? null;

                // حفظ message_id فقط بدون وضع remember = 1
                // تأكيد وصول التذكير (remember = 1) سيتم عبر الـ Webhook عند وصول delivered أو read
                if ($sentMessageId) {
                    $eventUser->update(['message_id' => $sentMessageId]);
                }

                WattsChatModel::create([
                    'phone'          => $to,
                    'name'           => 'Admin',
                    'message'        => $templateName,
                    'is_sent_by_me'  => true,
                    'message_id'     => $sentMessageId ?? 0,
                    'from'           => 'Admin',
                    'template_name'  => $templateName,
                    'event_user_id'  => $eventUser->id,
                    'event_id'       => $event->id,
                    'phone_numer_id' => $phoneNumberId,
                ]);

                $emit('info', "📤 [{$eventUser->id}] تم قبول الطلب من ميتا للرقم {$to} (phone_numer_id: {$phoneNumberId}, Message ID: {$sentMessageId}) - بانتظار تأكيد التسليم عبر الـ Webhook");
                return true;
            }

            $errorMsg     = $bodyData['error']['message'] ?? $bodyRaw;
            $errorDetails = $bodyData['error']['error_data']['details'] ?? '';
            $eventUser->update(['status' => 'failed-v2', 'remember' => 0]);
            $emit('error', "❌ [{$eventUser->id}] فشل الإرسال من ميتا للرقم {$to} (phone_numer_id: {$phoneNumberId}, HTTP {$statusCode}): {$errorMsg} | {$errorDetails}");
            return false;
        } catch (\Exception $e) {
            $eventUser->update(['status' => 'failed-v2', 'remember' => 0]);
            $emit('error', "❌ [{$eventUser->id}] استثناء أثناء الإرسال (old_send) للرقم {$to}: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * Send a text-only utility reminder template (3 body variables, no media header, no button).
     */
    private static function sendUtilityReminderTemplate(
        string $to,
        string $templateName,
        string $language,
        $param1,
        $param2,
        $param3,
        $phoneNumberId,
        ?string $token
    ) {
        $cleanParam = function ($val): string {
            if (empty($val)) {
                return '-';
            }
            $str = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : (string) $val;
            $str = preg_replace('/[\r\n\t]+/', ' ', $str);
            $str = trim(preg_replace('/\s{2,}/u', ' ', $str));
            return $str !== '' ? $str : '-';
        };

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type'    => 'individual',
            'to'                => $to,
            'type'              => 'template',
            'template'          => [
                'name'       => $templateName,
                'language'   => ['code' => $language],
                'components' => [
                    [
                        'type'       => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $cleanParam($param1)],
                            ['type' => 'text', 'text' => $cleanParam($param2)],
                            ['type' => 'text', 'text' => $cleanParam($param3)],
                        ],
                    ],
                    [
                        'type'       => 'button',
                        'sub_type'   => 'quick_reply',
                        'index'      => '0',
                        'parameters' => [
                            [
                                'type'    => 'payload',
                                'payload' => 'event_details',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $client = new \GuzzleHttp\Client();

        return $client->post("https://graph.facebook.com/v18.0/{$phoneNumberId}/messages", [
            'http_errors' => false,
            'headers'     => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type'  => 'application/json',
            ],
            'json' => $payload,
        ]);
    }

    /**
     * Send reminder via UltraMsg API.
     */
    private static function sendViaUltraMsg(
        Events $event,
        EventUsers $eventUser,
        string $to,
        string $urlImage,
        string $dateWithDay,
        string $formattedTime,
        callable $emit
    ): bool {
        $ultramsgToken = config('services.ultramsg.token');
        $instanceId    = config('services.ultramsg.instance_id');

        if (empty($ultramsgToken) || empty($instanceId)) {
            $emit('error', "❌ [{$eventUser->id}] بيانات UltraMsg غير مضبوطة في .env (ULTRAMSG_TOKEN / ULTRAMSG_INSTANCE_ID)");
            return false;
        }

        $client  = new \UltraMsg\WhatsAppApi($ultramsgToken, $instanceId);
        $caption = "ضيفتنـا الغاليـة , ننتظـرك يوم " . $dateWithDay
            . " في تمــام الساعة " . $formattedTime
            . "  تشرفينــا لحضور " . $event->name . ' 🌺🌺 ';

        try {
            $api = $client->sendImageMessage($to, $urlImage, $caption, 0, 'SDK', true);
            $client->sendLocationMessage($to, $event->address, $event->lat, $event->long, 0, 'SDK');

            if (!empty($api) && isset($api['sent']) && $api['sent'] == 'true'
                && isset($api['message']) && $api['message'] == 'ok') {
                $eventUser->update(['remember' => 1]);
                $emit('info', "✅ [{$eventUser->id}] تم الإرسال (UltraMsg) إلى {$to}");
                return true;
            }

            $errResp = json_encode($api, JSON_UNESCAPED_UNICODE);
            $emit('error', "❌ [{$eventUser->id}] فشل الإرسال (UltraMsg) إلى {$to}: {$errResp}");
            return false;
        } catch (\Exception $e) {
            $emit('error', "❌ [{$eventUser->id}] خطأ (UltraMsg) للرقم {$to}: {$e->getMessage()}");
            return false;
        }
    }

    /**
     * جلب phone_numer_id من NewSetting أو من إعدادات الدولة في Setting
     */
    public static function getPhoneId($id, $fallbackPhoneId = null)
    {
        if (!empty($id)) {
            $data = NewSetting::where('id', $id)->first();
            if (!empty($data) && !empty($data->phone_numer_id)) {
                return $data->phone_numer_id;
            }
        }

        if (!empty($fallbackPhoneId)) {
            return $fallbackPhoneId;
        }

        return Setting::first()?->phone_numer_id ?? null;
    }
}
