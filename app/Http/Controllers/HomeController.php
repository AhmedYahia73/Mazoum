<?php
namespace App\Http\Controllers;

use App\Events\WattsChat as WattsChatEvent;
use App\Jobs\GenerateEventUserQrJob;
use App\Models\Admin;
use App\Models\CongratulationMessages;
use App\Models\Desgins;
use App\Models\EventMessages;
use App\Models\Events;
use App\Models\EventUserActions;
use App\Models\EventUserLogs;
use App\Models\EventUsers;
use App\Models\Logs;
use App\Models\NewSetting;
use App\Models\Notifications;
use App\Models\Orders;
use App\Models\Parking;
use App\Models\Pricing; 
use App\Models\Qr_Code;
use App\Models\Setting;
use App\Models\WattsChat as WattsChatModel;
use App\Models\WebDesgins;
use App\Services\PricingCurrencyService;
use App\Services\QrCodeGeneratorService;
use App\Services\WhatsApp\EventUserStatusGuardService;
use App\Services\WhatsApp\WhatsAppFreeMessageService;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Intervention\Image\ImageManagerStatic as Image;
use IntlDateFormatter;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class HomeController extends Controller
{

    public function index(){ 
        $Pricing = Pricing::get();
        if (auth()->check()) {
            $pricingService = app(PricingCurrencyService::class);
            $currencyId = $pricingService->getCurrencyIdForUser(auth()->user());
            $Pricing = $Pricing->map(function ($package) use ($pricingService, $currencyId) {
                return $pricingService->formatPricingForUser($package, $currencyId);
            });
        }
        $Desgins = WebDesgins::get();
        $desgns_2 = Desgins::get();
        return response()->json([
            "Pricing" => $Pricing,
            "Desgins" => $Desgins,
            "desgns_2" => $desgns_2,
        ]);
    }


    public function test()
    {
        return 'test';
    }


  	public function webhook_v1(Request $request)
    {

      	info('webhook get is working');

        $setting = Setting::first();

        $setting->update([
         'en_description' => 'good boy'
        ]);

        DB::table('setting')->update([ 'en_description' => 'good boy v5']);

        $data = $request->hub_challenge;
        return $data;
    }
 
    public function new_webhook_post(Request $request)
    {
        Log::info('WEBHOOK POST RECEIVED', $request->all());

        $data = $request->all();
        $setting = Setting::first();
        $token = $setting?->access_token;
        $language = 'ar';
        $from = 'sa';

        // تسجيل اللوج الأساسي
        $log = Logs::create([
            'log' => json_encode($data),
            'type' => gettype($data)
        ]);

        // استخراج قيمة الـ value والـ phone_number_id بسهولة وبدون أخطاء
        $value = data_get($data, 'entry.0.changes.0.value');
        $sentPhoneId = data_get($value, 'metadata.phone_number_id');

        // منع معالجة نفس الرسالة الواردة مرتين (حماية من تكرار Webhook أو Retry من Meta)
        $incomingMessageId = data_get($value, 'messages.0.id');
        if (!empty($incomingMessageId)) {
            $dedupKey = 'wa_webhook_msg_' . $incomingMessageId;
            if (!Cache::add($dedupKey, true, 300) || WattsChatModel::where('message_id', $incomingMessageId)->exists()) {
                Log::info("Webhook duplicate message skipped: {$incomingMessageId}");
                return response()->json(['status' => 'ok', 'duplicate' => true], 200);
            }
        }

        if ($sentPhoneId) {
            $phone_numer_id = $sentPhoneId;
            $new_setting = NewSetting::with('country')
                ->where('phone_numer_id', $phone_numer_id)
                ->first();

            $from = $new_setting?->country?->name ?? 'sa';
        } else {
            $new_setting = null;
            $phone_numer_id = $setting?->sa_phone_numer_id;
        }

        // -------------------------------------------------------------
        // 0. الرد التلقائي عند موافقة العميل على طلب إذن الاتصال (call_permission_reply)
        // -------------------------------------------------------------
        if (data_get($value, 'messages.0.interactive.type') === 'call_permission_reply') {
            $replyPhone = preg_replace('/[^0-9]/', '', (string) data_get($value, 'messages.0.from'));
            $replyMsgId = data_get($value, 'messages.0.id');
            $replyChoice = data_get($value, 'messages.0.interactive.call_permission_reply.response');
            $senderName = data_get($value, 'contacts.0.profile.name');

            if ($replyPhone && $replyMsgId && !WattsChatModel::where('message_id', $replyMsgId)->exists()) {
                WattsChatModel::create([
                    'phone' => $replyPhone,
                    'name' => $senderName,
                    'message' => $replyChoice === 'accept' ? 'تمت الموافقة على طلب الاتصال' : 'تم رفض طلب الاتصال',
                    'is_sent_by_me' => false,
                    'status' => 'received',
                    'message_type' => 'call_permission_reply',
                    'message_id' => $replyMsgId,
                    'from' => $from,
                    'phone_numer_id' => $phone_numer_id,
                    'meta_payload' => json_encode(data_get($value, 'messages.0'), JSON_UNESCAPED_UNICODE),
                ]);
            }

            if ($replyChoice === 'accept' && !empty($replyPhone) && !empty($phone_numer_id)) {
                $replyToken = $new_setting
                    ? \App\Services\WhatsApp\WhatsAppCallingService::resolveAccessToken($new_setting)
                    : $token;

                $confirmText = 'تم تأكيد السماح بالاتصال بنجاح، شكراً لك.';
                if (!empty($replyToken)) {
                    $sendRes = \App\Services\WhatsApp\WhatsAppCallingService::sendTextMessage(
                        (string) $phone_numer_id,
                        (string) $replyToken,
                        $replyPhone,
                        $confirmText
                    );

                    if ($sendRes['status']) {
                        $sentMsgId = data_get($sendRes, 'data.messages.0.id');
                        WattsChatModel::create([
                            'phone' => $replyPhone,
                            'name' => 'Admin',
                            'message' => $confirmText,
                            'is_sent_by_me' => true,
                            'status' => 'sent',
                            'message_type' => 'text',
                            'message_id' => $sentMsgId,
                            'from' => $from,
                            'phone_numer_id' => $phone_numer_id,
                        ]);
                    }
                }
            }

            return response()->json(['status' => 'ok'], 200);
        }

        // -------------------------------------------------------------
        // 1. معالجة الرسائل التلقائية المعتمدة على آخر رسالة من الأدمن أو إرسال كلمة معزوم
        // -------------------------------------------------------------
        $my_msg = false;
        $message_id = 0;
        $customerPhone = null;
        $is_invitation_sent = false;

        $incomingText = trim(
            data_get($value, 'messages.0.text.body') 
            ?? data_get($value, 'messages.0.button.text') 
            ?? data_get($value, 'messages.0.interactive.button_reply.title') 
            ?? ''
        );
        $cleanText = mb_strtolower($incomingText);
        $normalizedText = preg_replace('~[\x{064B}-\x{065F}]~u', '', $cleanText);
        $isMazoum = ($normalizedText === 'معزوم' || mb_strpos($normalizedText, 'معزوم') !== false || $cleanText === 'mazoum');

        if (isset($value['messages'][0])) {
            $messageData = $value['messages'][0];
            $message_id = $messageData['id'];
            $customerPhone = preg_replace('/[^0-9]/', '', $messageData['from'] ?? '');

            $last_msg = WattsChatModel::where('phone', $customerPhone)
                ->whereNotNull('message')
                ->where('is_sent_by_me', 1)
                ->orderByDesc('id')
                ->first();

            if ($last_msg) {
                $user_msgs_count = WattsChatModel::where('phone', $customerPhone)
                    ->whereNotNull('message')
                    ->where('is_sent_by_me', 0)
                    ->where('id', '>', $last_msg->id)
                    ->count();

                $my_msg = str_starts_with($last_msg->message, '... ') && $user_msgs_count === 0;

                Log::info($my_msg 
                    ? "::::::::::::::::::::::::::::::" . $last_msg->message 
                    : "_____________________________________" . $last_msg->message
                );
            }
        }

        if (($isMazoum || ($my_msg && isset($last_msg))) && $customerPhone) {
            $user_event = null;

            // 1. محاولة جلب المستخدم من آخر رسالة شات
            if (isset($last_msg) && !empty($last_msg->event_user_id)) {
                $user_event = EventUsers::where('id', $last_msg->event_user_id)->with(['event.user'])->first();
            }

            // 2. إذا لم يتوفر في آخر رسالة، جلب المستخدم برقم الهاتف
            if (!$user_event) {
                $user_event = EventUsers::where(function ($q) use ($customerPhone, $messageData) {
                    $rawFrom = $messageData['from'] ?? $customerPhone;
                    $q->where('mobile', $customerPhone)
                      ->orWhere('mobile', '+' . $customerPhone)
                      ->orWhere('phone_number', $customerPhone)
                      ->orWhere('phone_number', '+' . $customerPhone);
                    if ($rawFrom !== $customerPhone) {
                        $q->orWhere('mobile', $rawFrom)
                          ->orWhere('mobile', '+' . $rawFrom)
                          ->orWhere('phone_number', $rawFrom)
                          ->orWhere('phone_number', '+' . $rawFrom);
                    }
                })->with(['event.user'])->orderByDesc('id')->first();
            }

            $event = $user_event?->event;

            if ($user_event && $event) {
                $param_1 = $user_event->name;
                $param_2 = $event->title;
                $param_3 = Carbon::parse($event->date)->locale('ar')->translatedFormat('l') . ' ' . Carbon::parse($event->date)->locale('ar')->translatedFormat('j F Y');
                // التأكد من أن التاريخ كائن DateTime أو Carbon
                $date = $event->date instanceof DateTime 
                    ? $event->date 
                    : new DateTime($event->date);

                // إعداد المنسق للتقويم الهجري مع اللغة العربية
                $formatter = new IntlDateFormatter(
                    'ar_SA@calendar=islamic-umalqura', // تقويم أم القرى باللغة العربية
                    IntlDateFormatter::FULL,
                    IntlDateFormatter::NONE,
                    'Asia/Riyadh',                     // المنطقة الزمنية المناسبة للتقويم
                    IntlDateFormatter::TRADITIONAL,
                    'd MMMM yyyy'                      // d: اليوم، MMMM: اسم الشهر كاملاً بالعربي، yyyy: السنة
                );

                $param_4 = $formatter->format($date) . "هـ";
                $param_5 = $event->address;
                $param_6 = $event->time ? $event->time . ' مساءً ' : '07:00 مساءً';
                $param_7 = $user_event->users_count;
                $sendType = $event->send_type ?: 'image';
                if ($sendType === 'video') {
                    $template_name = 'wedding__video';
                    $media_url = $event->video;
                } elseif ($sendType === 'pdf') {
                    $template_name = 'wedding__pdf';
                    $media_url = $event->pdf;
                } else {
                    $template_name = 'wedding_data_v25';
                    $media_url = $event->file;
                }

                try {
                    $response = WhatsAppFreeMessageService::sendInvitationMessage(
                        $customerPhone,
                        [
                            'param_1' => $param_1,
                            'param_2' => $param_2,
                            'param_3' => $param_3,
                            'param_4' => $param_4,
                            'param_5' => $param_5,
                            'param_6' => $param_6,
                            'param_7' => $param_7,
                            'media_type' => $sendType,
                            'media_url' => $media_url,
                            'image_url' => $media_url,
                        ],
                        $phone_numer_id,
                        $token
                    );

                    if ($response && $response->getStatusCode() == 200) {
                        $resBody = json_decode($response->getBody()->getContents(), true);
                        $sent_message_id = $resBody['messages'][0]['id'] ?? $message_id;

                        if ($user_event->is_sent !== 'yes') {
                            $event->user?->decrement('balance', $user_event->users_count);
                        }

                        $senderSetting = \App\Services\EventInvitationService::resolveSenderSetting($phone_numer_id, $event->phone_setting_id);
                        $userEventUpdate = [
                            'is_sent' => 'yes',
                            'sent_from' => 'dashboard',
                            'status' => 'sent',
                            'message_id' => $sent_message_id,
                            'send_type' => 'meta',
                        ];
                        if ($senderSetting) {
                            $userEventUpdate['new_seeting_id'] = $senderSetting->id;
                            if (!empty($senderSetting->phone_number)) {
                                $userEventUpdate['phone_number'] = $senderSetting->phone_number;
                            }
                        }

                        $user_event->update($userEventUpdate);

                        WattsChatModel::create([
                            'phone' => $customerPhone,
                            'name' => 'Admin',
                            'message' => $template_name,
                            'is_sent_by_me' => true,
                            'message_id' => $sent_message_id,
                            'from' => $from,
                            'template_name' => $template_name,
                            'event_user_id' => $user_event->id,
                            'event_id' => $event->id,
                        ]);

                        $is_invitation_sent = true;
                    }
                } catch (\Throwable $e) {
                    Log::error('SendWeddingDataV1ArTemplate Error in webhook: ' . $e->getMessage());
                }
            }
        }

        // -------------------------------------------------------------
        // 2. تحديثات الحالة (Statuses: Delivered, Read, Failed, Sent)
        // -------------------------------------------------------------
        $statuses = data_get($value, 'statuses.0');
        if ($statuses) {
            $message_id = $statuses['id'];
            $status = $statuses['status'];
            $recipientPhone = $statuses['recipient_id'] ?? 'غير معروف';

            $check_user_event = EventUsers::where('message_id', $message_id)->first();
            if (!$check_user_event) {
                $chatRecord = WattsChatModel::where('message_id', $message_id)->whereNotNull('event_user_id')->first();
                if ($chatRecord) {
                    $check_user_event = EventUsers::find($chatRecord->event_user_id);
                }
            }

            $log->update([
                'event_user_id' => $check_user_event?->id ?? 0,
                'event_id' => $check_user_event?->event_id ?? 0,
                'message_id' => $message_id
            ]);

            $error_code = data_get($statuses, 'errors.0.code');
            $error_title = data_get($statuses, 'errors.0.title');
            $error_details = data_get($statuses, 'errors.0.error_data.details') ?? data_get($statuses, 'errors.0.message');

            if ($status === 'delivered') {
                Log::info("✅ Webhook: تم وصول الرسالة بنجاح للعميل (delivered) | الرقم: {$recipientPhone} | EventUser ID: " . ($check_user_event?->id ?? 0) . " | Event ID: " . ($check_user_event?->event_id ?? 0) . " | Message ID: {$message_id}");
            } elseif ($status === 'read') {
                Log::info("👀 Webhook: تم قراءة الرسالة (read) | الرقم: {$recipientPhone} | EventUser ID: " . ($check_user_event?->id ?? 0) . " | Message ID: {$message_id}");
            } elseif ($status === 'sent') {
                Log::info("📤 Webhook: تم إرسال الرسالة من ميتا وجاري التوصيل (sent) | الرقم: {$recipientPhone} | EventUser ID: " . ($check_user_event?->id ?? 0) . " | Message ID: {$message_id}");
            } elseif ($status === 'failed') {
                Log::error("❌ Webhook: فشل وصول الرسالة للعميل (failed) | الرقم: {$recipientPhone} | EventUser ID: " . ($check_user_event?->id ?? 0) . " | Event ID: " . ($check_user_event?->event_id ?? 0) . " | الكود: {$error_code} | المشكلة: {$error_title} | التفاصيل: {$error_details}");
            }

            $events_users = EventUsers::where('message_id', $message_id)->get();

            $chatRecordForReminder = WattsChatModel::where('message_id', $message_id)->first();
            $templateNameForStatus = $chatRecordForReminder?->template_name;
            $isReminderTemplate = EventUserStatusGuardService::isReminderTemplate($templateNameForStatus);
            $shouldUpdateEventUserStatus = EventUserStatusGuardService::shouldUpdateEventUserFromWebhookStatus($templateNameForStatus);

            // تحديث حالة التوصيل (sent/delivered/read/failed) فقط لرسالة الدعوة الأساسية المحفوظة في event_users.message_id
            // وتجاهل الرسائل الثانوية (التذكير، الرد التلقائي، الرسائل المخصصة) وبدون الكتابة فوق attend/not-attend أو الرجوع لحالة أقدم
            if ($shouldUpdateEventUserStatus) {
                foreach ($events_users as $user_event) {
                    $updateData = [
                        'log' => json_encode($data),
                        'error_title' => $error_title ?? $user_event->error_title,
                        'error' => $error_details ?? $user_event->error,
                    ];

                    if (EventUserStatusGuardService::canApplyDeliveryStatus($user_event->status, $status)) {
                        $updateData['status'] = $status;
                    }

                    if ($status === 'delivered') {
                        $updateData['is_delivered'] = 'yes';
                    }

                    if ($status === 'read') {
                        $updateData['is_read'] = 'yes';
                    }

                    if ($status === 'failed') {
                        $updateData['is_delivered'] = null;
                        Log::warning("❌ Webhook: فشل وصول رسالة الدعوة | EventUser ID: {$user_event->id} | الرقم: {$recipientPhone} | الكود: {$error_code} | السبب: {$error_title}");
                    }

                    $user_event->update($updateData);

                    EventUserLogs::create([
                        'log' => json_encode($data),
                        'event_id' => $user_event->event_id,
                        'event_user_id' => $user_event->id,
                        'message_id' => $message_id,
                        'status' => $status,
                        'error_title' => $error_title,
                        'error_details' => $error_details,
                    ]);
                }
            }

            // معالجة حالة التذكير (car_msg3_ / reminder) بشكل مستقل دون تعديل event_users.status
            if ($isReminderTemplate && $check_user_event) {
                if ($status === 'delivered' || $status === 'read') {
                    $check_user_event->update(['remember' => 1]);
                    Log::info("✅ Webhook: تم تأكيد وصول رسالة التذكير للعميل (remember = 1) | EventUser ID: {$check_user_event->id} | الرقم: {$recipientPhone} | Message ID: {$message_id}");
                } elseif ($status === 'failed') {
                    $check_user_event->update(['remember' => 0]);
                    Log::warning("❌ Webhook: فشل وصول رسالة التذكير وتم تصفير remember=0 | EventUser ID: {$check_user_event->id} | الرقم: {$recipientPhone} | Message ID: {$message_id}");
                }

                EventUserLogs::create([
                    'log' => json_encode($data),
                    'event_id' => $check_user_event->event_id,
                    'event_user_id' => $check_user_event->id,
                    'message_id' => $message_id,
                    'status' => $status,
                    'error_title' => $error_title,
                    'error_details' => $error_details,
                ]);
            }

            Parking::where('message_id', $message_id)->update(['status' => $status]);

            // تسجيل الرسالة في WattsChat لو مش موجودة وحالتها sent
            if ($status === 'sent' && !WattsChatModel::where('message_id', $message_id)->exists()) {
                $recipient = $statuses['recipient_id'] ?? null;
                $userName = $check_user_event?->name;
                $fromSent = ($sentPhoneId && $sentPhoneId == ($setting->sa_phone_numer_id ?? null)) ? 'sa' : 'kw';

                if ($recipient) {
                    WattsChatModel::create([
                        'phone' => preg_replace('/[^0-9]/', '', $recipient),
                        'name' => $userName,
                        'message' => null,
                        'template_name' => null,
                        'is_sent_by_me' => true,
                        'message_id' => $message_id,
                        'from' => $fromSent,
                    ]);
                }
            }

            \App\Services\WhatsApp\MetaChatSyncService::syncStatusesFromWebhook($value);
        }

        // -------------------------------------------------------------
        // 3. التفاعل مع الأزرار (Interactive Buttons)
        // -------------------------------------------------------------
        $buttonPayload = data_get($value, 'messages.0.button.payload')
            ?? data_get($value, 'messages.0.interactive.button_reply.id')
            ?? data_get($value, 'messages.0.interactive.list_reply.id')
            ?? data_get($value, 'messages.0.button.text');
        if (in_array(trim((string) $buttonPayload), ['تفاصيـل المناسبـة', 'تفاصيل المناسبة'], true)) {
            $buttonPayload = 'event_details';
        }
        $contextId = data_get($value, 'messages.0.context.id');

        if ($buttonPayload && !$is_invitation_sent) {
            $message_id = $contextId ?? data_get($value, 'messages.0.id');
            $status = $buttonPayload;

            if ($message_id) {
                $log->update(['message_id' => $message_id]);
            }

            $user_event = null;
            if ($contextId) {
                $user_event = EventUsers::where('message_id', $contextId)->first();
            }
            if (!$user_event && $message_id) {
                $user_event = EventUsers::where('message_id', $message_id)->first();
            }
            if (!$user_event) {
                $fromPhone = data_get($value, 'messages.0.from');
                $customerPhone = preg_replace('/[^0-9]/', '', (string)$fromPhone);
                if ($customerPhone) {
                    $user_event = EventUsers::where(function ($q) use ($customerPhone, $fromPhone) {
                        $q->where('mobile', $fromPhone)
                          ->orWhere('mobile', $customerPhone)
                          ->orWhere('mobile', '+' . $customerPhone)
                          ->orWhere('phone_number', $customerPhone)
                          ->orWhere('phone_number', '+' . $customerPhone);
                    })->orderByDesc('id')->first();
                }
            }

            $fromPhone = data_get($value, 'messages.0.from');
            $to = $user_event?->mobile ?? $fromPhone;
            if ($to) {
                $to = preg_replace('/[^0-9]/', '', (string)$to);
            }

            if ($user_event) {
                $user_event->update(['log' => json_encode($data)]);

                EventUserLogs::create([
                    'log' => json_encode($data),
                    'event_id' => $user_event->event_id,
                    'event_user_id' => $user_event->id,
                    'message_id' => $message_id,
                    'status' => $status,
                ]);

                $event = Events::find($user_event->event_id);
                $to = $user_event->mobile ?: $to;
                if ($to) {
                    $to = preg_replace('/[^0-9]/', '', (string)$to);
                }

                // أداء الزر: تفاصيل المناسبة
                if ($status === 'event_details' && $event) {
                    $template_name = 'wedding___details';
                    try {
                        $response = WhatsAppFreeMessageService::sendEventDetailsMessage($to, $event, $phone_numer_id, $token);
                        if ($response && $response->getStatusCode() == 200) {
                            $bodyL = json_decode($response->getBody()->getContents(), true);
                            log_sent_watts_message($to, $template_name, $bodyL['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                        }
                    } catch (\Throwable $e) {
                        Log::error('Send free event_details Error in webhook: ' . $e->getMessage());
                    }
                }

                // أداء الزر: تأكيد الحضور (مع أو بدون QR)
                if ($status === 'attend' && $event) {
                    if ($event->showing_qr === 'yes') {
                        $available = min(max(1, (int)$user_event->users_count), 10);

                        if ($available == 1) {
                            $this->confirmAttendanceAndSendQrLink($user_event, $event, 1, $to, $phone_numer_id, $token);
                        } else {
                            $user_event->update([
                                'is_accepted' => 'yes',
                                'status' => 'attend',
                            ]);
                            $this->createNotification($user_event, 'accept_event');

                            $template_name6 = 'flow_' . $available;
                            try {
                                $response6 = WhatsAppFreeMessageService::sendAttendeesCountSelectionMessage($to, $available, $phone_numer_id, $token);
                                if ($response6 && $response6->getStatusCode() == 200) {
                                    $body6 = json_decode($response6->getBody()->getContents(), true);
                                    log_sent_watts_message($to, $template_name6, $body6['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                                }
                            } catch (\Throwable $e) {
                                Log::error("Send free attendees count selection error: " . $e->getMessage());
                            }
                        }
                    } else {
                        $user_event->update([
                            'is_accepted' => 'yes',
                            'status' => 'attend',
                        ]);
                        $template_name2 = 'send_congratulation_ar_new';
                        try {
                            $response2 = WhatsAppFreeMessageService::sendCongratulationPromptMessage($to, $phone_numer_id, $token);
                            if ($response2 && $response2->getStatusCode() == 200) {
                                $body2 = json_decode($response2->getBody()->getContents(), true);
                                log_sent_watts_message($to, $template_name2, $body2['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                            }
                        } catch (\Throwable $e) {
                            Log::error("Send free congratulation error in attend: " . $e->getMessage());
                        }
                    }
                }

                // أداء الزر: الاعتذار
                if ($status === 'not-attend' && $event) {
                    $this->createNotification($user_event, 'refuse_event');
                    Qr_Code::where('event_user_id', $user_event->id)->delete();

                    $user_event->update([
                        'scan' => null,
                        'scan_at' => null,
                        'is_refused' => 'yes',
                        'is_accepted' => 'no',
                        'status' => 'not-attend',
                        'accept_count' => 0,
                    ]);

                    $template_name = 'wedding_data_v3_ar';
                    try {
                        $response = WhatsAppFreeMessageService::sendApologyPromptMessage($to, $phone_numer_id, $token);
                        if ($response && $response->getStatusCode() == 200) {
                            $bodyR = json_decode($response->getBody()->getContents(), true);
                            log_sent_watts_message($to, $template_name, $bodyR['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                        }
                    } catch (\Throwable $e) {
                        Log::error("Send free apology prompt error: " . $e->getMessage());
                    }
                }

                // أداء الزر: الموقع والتاريخ
                if ($status === 'location' && $event) {
                    $template_name = 'wedding_data_v7_ar';
                    try {
                        $response = WhatsAppFreeMessageService::sendLocationMessage($to, $event, $user_event->name, $phone_numer_id, $token);
                        if ($response && $response->getStatusCode() == 200) {
                            $bodyL = json_decode($response->getBody()->getContents(), true);
                            log_sent_watts_message($to, $template_name, $bodyL['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                        }
                    } catch (\Throwable $e) {
                        Log::error("Send free location error: " . $e->getMessage());
                    }
                }

                if ($status === 'date' && $event) {
                    $template_name = 'wedding_data_v9_ar';
                    try {
                        $dateMsg = "📅 تاريخ المناسبة: " . $event->date;
                        $response = WhatsAppFreeMessageService::sendText($to, $dateMsg, $phone_numer_id, $token);
                        if ($response && $response->getStatusCode() == 200) {
                            $bodyD = json_decode($response->getBody()->getContents(), true);
                            log_sent_watts_message($to, $template_name, $bodyD['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                        }
                    } catch (\Throwable $e) {
                        Log::error("Send free date error: " . $e->getMessage());
                    }
                }

                // أداء الزر: reply__message
                if ($status === 'reply__message') {
                    $template_name = 'reply__message';
                    try {
                        $replyText = "أهلاً بك، يرجى كتابة استفسارك أو رسالتك وسنقوم بالرد عليك في أقرب وقت 💬";
                        $response = WhatsAppFreeMessageService::sendText($to, $replyText, $phone_numer_id, $token);
                        if ($response && $response->getStatusCode() == 200) {
                            $bodyR = json_decode($response->getBody()->getContents(), true);
                            log_sent_watts_message($to, $template_name, $bodyR['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                        }
                    } catch (\Throwable $e) {
                        Log::error('Send free reply__message Error in webhook: ' . $e->getMessage());
                    }
                }

                // أداء الزر: price_quote
                if ($status === 'price_quote') {
                    $template_name = 'price_quote';
                    try {
                        $quoteText = "مرحباً بك، يسعدنا تزويدك بعرض الأسعار والتفاصيل. يرجى تزويدنا بمتطلبات مناسبتك وسيتواصل معك فريق العمل فوراً 📋";
                        $response = WhatsAppFreeMessageService::sendText($to, $quoteText, $phone_numer_id, $token);
                        if ($response && $response->getStatusCode() == 200) {
                            $bodyR = json_decode($response->getBody()->getContents(), true);
                            log_sent_watts_message($to, $template_name, $bodyR['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                        }
                    } catch (\Throwable $e) {
                        Log::error('Send free price_quote Error in webhook: ' . $e->getMessage());
                    }
                }

                // تسجيل طلب الموقع فقط دون تغيير status لأزرار تفاعلية أخرى
                if ($status === 'location') {
                    $user_event->update(['get_location' => 'yes']);
                }
            } else {
                // إذا لم يوجد سجل لمستخدم المناسبة وكان الزر reply__message أو price_quote
                if (in_array($status, ['reply__message', 'price_quote']) && $to) {
                    $template_name = $status;
                    try {
                        $msgText = ($status === 'price_quote')
                            ? "مرحباً بك، يسعدنا تزويدك بعرض الأسعار والتفاصيل. يرجى تزويدنا بمتطلباتك وسيتواصل معك فريق العمل فوراً 📋"
                            : "أهلاً بك، يرجى كتابة استفسارك أو رسالتك وسنقوم بالرد عليك في أقرب وقت 💬";
                        $response = WhatsAppFreeMessageService::sendText($to, $msgText, $phone_numer_id, $token);
                        if ($response && $response->getStatusCode() == 200) {
                            $bodyR = json_decode($response->getBody()->getContents(), true);
                            log_sent_watts_message($to, $template_name, $bodyR['messages'][0]['id'] ?? null, null, $phone_numer_id);
                        }
                    } catch (\Throwable $e) {
                        Log::error("Send {$template_name} Error in webhook: " . $e->getMessage());
                    }
                }
            }

            // حالات Contacts المعالجة
            $wa_id = data_get($value, 'contacts.0.wa_id') ?? data_get($value, 'messages.0.from');
            if ($wa_id) {
                $this->handleContactActions($wa_id, $status, $phone_numer_id, $token, $language);
            }
        }

        // -------------------------------------------------------------
        // 4. معالجة WhatsApp Flow (nfm_reply)
        // -------------------------------------------------------------
        $interactiveType = data_get($value, 'messages.0.interactive.type');
        if ($interactiveType === 'nfm_reply') {
            $msg = $value['messages'][0];
            $mobile = $msg['from'] ?? null;
            $context_id = $msg['context']['id'] ?? null;

            $response_json = json_decode(data_get($msg, 'interactive.nfm_reply.response_json', '{}'), true);
            $raw_value = $response_json['screen_0___0'] ?? null;
            $users_count = $raw_value ? (int) explode('_', $raw_value)[1] : null;

            if ($users_count && $mobile) {
                $user_event = EventUsers::where(function ($q) use ($mobile) {
                    $q->where('mobile', $mobile)->orWhere('mobile', '+' . $mobile);
                })->when($context_id, function ($q) use ($context_id) {
                    $q->orWhere('message_id', $context_id);
                })->orderByDesc('id')->first();

                if ($user_event) {
                    $this->confirmAttendanceAndSendQrLink(
                        $user_event,
                        $user_event->event,
                        $users_count,
                        $mobile,
                        $phone_numer_id,
                        $token
                    );
                }
            }
        }

        // -------------------------------------------------------------
        // 5. استقبال الرسائل النصية العادية والتهاني
        // -------------------------------------------------------------
        $textBody = data_get($value, 'messages.0.text.body');
        $textFrom = data_get($value, 'messages.0.from');

        if ($textBody && $textFrom && !$is_invitation_sent && !$isMazoum) {
            $customerPhone = preg_replace('/[^0-9]/', '', $textFrom);

            $cleanIncoming = trim($textBody);
            $handledSpecialText = false;
            if (in_array($cleanIncoming, ['reply__message', 'price_quote'])) {
                try {
                    $replyMsg = ($cleanIncoming === 'price_quote')
                        ? "مرحباً بك، يسعدنا تزويدك بعرض الأسعار والتفاصيل. يرجى تزويدنا بمتطلبات مناسبتك وسيتواصل معك فريق العمل فوراً 📋"
                        : "أهلاً بك، يرجى كتابة استفسارك أو رسالتك وسنقوم بالرد عليك في أقرب وقت 💬";
                    $response = WhatsAppFreeMessageService::sendText($textFrom, $replyMsg, $phone_numer_id, $token);
                    if ($response && $response->getStatusCode() == 200) {
                        $bodyR = json_decode($response->getBody()->getContents(), true);
                        log_sent_watts_message($textFrom, $cleanIncoming, $bodyR['messages'][0]['id'] ?? null, null, $phone_numer_id);
                    }
                } catch (\Throwable $e) {
                    Log::error("Send free {$cleanIncoming} Error from text in webhook: " . $e->getMessage());
                }
                $is_invitation_sent = true;
                $handledSpecialText = true;
            }

            if (!$handledSpecialText) {
            $user_event = EventUsers::where(function ($q) use ($customerPhone, $textFrom) {
                $q->where('mobile', $textFrom)
                  ->orWhere('mobile', $customerPhone)
                  ->orWhere('mobile', '+' . $customerPhone)
                  ->orWhere('phone_number', $customerPhone)
                  ->orWhere('phone_number', '+' . $customerPhone);
            })->orderByDesc('updated_at')->first();

            // حفظ الرسالة القادمة دائماً (سواء تهنئة أو رسالة مناسبة)
            if ($user_event && $user_event->status === 'attend') {
                CongratulationMessages::create([
                    'event_id' => $user_event->event_id,
                    'event_user_id' => $user_event->id,
                    'name' => $user_event->name,
                    'mobile' => $textFrom,
                    'message' => $textBody
                ]);
            } else {
                EventMessages::create([
                    'event_id' => $user_event?->event_id ?? 0,
                    'event_user_id' => $user_event?->id ?? 0,
                    'name' => $user_event?->name ?? '',
                    'mobile' => $textFrom,
                    'message' => $textBody
                ]);
            }

            $today = Carbon::today();
            $dailyCacheKey = 'watts_msg_tpl_' . $customerPhone . '_' . $today->toDateString();

            // فحص هل تم إرسال تمبلت wedding_data_v16_ar لهذا الرقم سابقاً ولم يتم الرد عليها بعد بـ wedding_data_v4_ar
            $isReplyToV16 = false;
            $v16Msg = null;

            if (isset($last_msg) && $last_msg && (in_array($last_msg->message, ['wedding_data_v16_ar', 'wedding_data_v16_ar_']) || in_array($last_msg->template_name, ['wedding_data_v16_ar', 'wedding_data_v16_ar_']))) {
                $v16Msg = $last_msg;
            } else {
                $v16Msg = WattsChatModel::where(function ($q) use ($customerPhone, $textFrom) {
                        $q->where('phone', $customerPhone)->orWhere('phone', $textFrom);
                    })
                    ->where('is_sent_by_me', 1)
                    ->where(function ($q) {
                        $q->where('template_name', 'wedding_data_v16_ar')
                          ->orWhere('message', 'wedding_data_v16_ar');
                    })
                    ->orderByDesc('id')
                    ->first();
            }

            if ($v16Msg) {
                // التحقق هل تم إرسال رد wedding_data_v4_ar بعد هذا التمبلت مسبقاً (لضمان أول رد فقط)
                $v4AlreadySent = WattsChatModel::where(function ($q) use ($customerPhone, $textFrom) {
                        $q->where('phone', $customerPhone)->orWhere('phone', $textFrom);
                    })
                    ->where('is_sent_by_me', 1)
                    ->where('id', '>', $v16Msg->id)
                    ->where(function ($q) {
                        $q->where('template_name', 'wedding_data_v4_ar')
                          ->orWhere('message', 'wedding_data_v4_ar');
                    })
                    ->exists();

                if (!$v4AlreadySent) {
                    $isReplyToV16 = true;
                }
            }

            if ($isReplyToV16) {
                Log::info("Sending wedding_data_v4_ar (free message) to {$textFrom} in response to wedding_data_v16_ar");
                try {
                    $thankText = "تم إرسال رسالتك لصاحب المناسبة بنجاح 🌷";
                    $response = WhatsAppFreeMessageService::sendText($textFrom, $thankText, $phone_numer_id, $token);

                    if ($response && $response->getStatusCode() == 200) {
                        $body = json_decode($response->getBody()->getContents(), true);
                        log_sent_watts_message($textFrom, 'wedding_data_v4_ar', $body['messages'][0]['id'] ?? null, $user_event?->name, $phone_numer_id);
                        Cache::put($dailyCacheKey, true, now()->endOfDay());
                        Log::info("wedding_data_v4_ar free message successfully sent to {$textFrom}");
                    } else {
                        Log::error("Failed sending wedding_data_v4_ar to {$textFrom}: status " . ($response ? $response->getStatusCode() : 'no response'));
                    }
                } catch (\Throwable $e) {
                    Log::error("Error sending wedding_data_v4_ar to {$textFrom}: " . $e->getMessage());
                }
            } else {
                // في الحالات الأخرى: التأكد من إرسال رسالة الترحيب message مرة واحدة فقط في اليوم لنفس الرقم
                $alreadySentToday = Cache::has($dailyCacheKey) || WattsChatModel::where(function ($q) use ($customerPhone, $textFrom) {
                        $q->where('phone', $customerPhone)
                          ->orWhere('phone', $textFrom);
                    })
                    ->where('is_sent_by_me', 1)
                    ->where(function ($q) {
                        $q->where('template_name', 'message')
                          ->orWhere('message', 'message')
                          ->orWhere('template_name', 'wedding_data_v4_ar')
                          ->orWhere('message', 'wedding_data_v4_ar');
                    })
                    ->whereDate('created_at', $today)
                    ->exists();

                if (!$alreadySentToday) {
                    Log::info("Sending message (free reply) to {$textFrom}");
                    try {
                        $welcomeText = "أهلاً بك، تم استلام رسالتك وسنقوم بالرد عليك في أقرب وقت ✨";
                        $response = WhatsAppFreeMessageService::sendText($textFrom, $welcomeText, $phone_numer_id, $token);

                        if ($response && $response->getStatusCode() == 200) {
                            $body = json_decode($response->getBody()->getContents(), true);
                            log_sent_watts_message($textFrom, 'message', $body['messages'][0]['id'] ?? null, $user_event?->name, $phone_numer_id);
                            Cache::put($dailyCacheKey, true, now()->endOfDay());
                        }
                    } catch (\Throwable $e) {
                        Log::error("Error sending message template to {$textFrom}: " . $e->getMessage());
                    }
                }
            }
            }
        }

        // -------------------------------------------------------------
        // 6. حفظ أي رسالة قادمة في WattsChatModel و Dispatch Event
        // -------------------------------------------------------------
        if (isset($value['messages'][0])) {
            $messageData = $value['messages'][0];
            $messageId = $messageData['id'];
            $type = $messageData['type'] ?? 'text';

            if (!WattsChatModel::where('message_id', $messageId)->exists()) {
                $customerPhone = preg_replace('/[^0-9]/', '', $messageData['from']);

                $messageText = match ($type) {
                    'text' => $messageData['text']['body'] ?? '',
                    'button' => $messageData['button']['text'] ?? '',
                    'interactive' => $messageData['interactive']['nfm_reply']['body'] 
                        ?? $messageData['interactive']['button_reply']['title'] 
                        ?? $messageData['interactive']['list_reply']['title'] 
                        ?? '',
                    default => '[' . $type . ']',
                };

                $senderName = data_get($value, 'contacts.0.profile.name');
                $incomingPhoneId = data_get($value, 'metadata.phone_number_id');
                $saPhoneId = $setting?->sa_phone_numer_id;
                $from = ($incomingPhoneId && $saPhoneId && $incomingPhoneId == $saPhoneId) ? 'sa' : 'kw';

                $chatMessage = WattsChatModel::create([
                    'phone' => $customerPhone,
                    'name' => $senderName,
                    'message' => $messageText,
                    'is_sent_by_me' => false,
                    'message_id' => $messageId,
                    'from' => $from,
                ]);

                try {
                    WattsChatEvent::dispatch($chatMessage);
                } catch (\Throwable $e) {
                    Log::warning('WattsChatEvent broadcast failed in webhook: ' . $e->getMessage());
                }
            }
        }

        return response()->json(['status' => 'ok'], 200);
    }

    /**
     * Helper Function لإطلاق الإشعارات وتقليل التكرار
     */
    private function createNotification($user_event, string $type)
    {
        Notifications::create([
            'add_by' => 'event_user',
            'user_id' => $user_event->id,
            'send_to_type' => 'user',
            'send_to_id' => $user_event->event->user_id,
            'en_title' => $user_event->event->title,
            'ar_title' => $user_event->event->title,
            'en_description' => $user_event->name,
            'ar_description' => $user_event->name,
            'type' => $type,
            'item_id' => $user_event->event->id,
            'user_event_id' => $user_event->id,
            'status' => $type,
        ]);
    }

    /**
     * Helper Function لإدارة ردود الحسابات والتأكيدات اليدوية
     */
    private function handleContactActions($mobile, $status, $phone_numer_id, $token, $language)
    {
        $cleanMobile = preg_replace('/[^0-9]/', '', $mobile);

        $user_event = EventUsers::whereHas('event', function ($e) {
            $e->whereIn('is_open', ['yes', 'current']);
        })->where(function ($q) use ($mobile, $cleanMobile) {
            $q->where('mobile', $mobile)
              ->orWhere('mobile', '+' . $cleanMobile)
              ->orWhere('mobile', $cleanMobile)
              ->orWhere('phone_number', $cleanMobile)
              ->orWhere('phone_number', '+' . $cleanMobile);
        })->orderByDesc('id')->first();

        if (!$user_event) {
            $user_event = EventUsers::where(function ($q) use ($mobile, $cleanMobile) {
                $q->where('mobile', $mobile)
                  ->orWhere('mobile', '+' . $cleanMobile)
                  ->orWhere('mobile', $cleanMobile)
                  ->orWhere('phone_number', $cleanMobile)
                  ->orWhere('phone_number', '+' . $cleanMobile);
            })->orderByDesc('id')->first();
        }

        if ($status === 'no' && $user_event) {
            $Qr_Code = Qr_Code::where('event_user_id', $user_event->id)->first();
            if ($Qr_Code) {
                $url_image = asset('qr_code/' . $Qr_Code->uu_id . '-test-qr.png');
                try {
                    WhatsAppFreeMessageService::sendQrCodeMessage($mobile, $url_image, $user_event->accept_count, $user_event->name, $phone_numer_id, $token);
                } catch (\Throwable $e) {
                    Log::error("handleContactActions resend QR error: " . $e->getMessage());
                }
            }
        }

        // عند الرد بـ "لا" على التهنئة أو الاعتذار
        if (in_array($status, ['no-congrato', 'no-apologize'])) {
            try {
                $thanksMsg = "شكراً لك، يسعـدنـا أن نراكـم في مناسبات قادمة 🌷";
                $response = WhatsAppFreeMessageService::sendText($mobile, $thanksMsg, $phone_numer_id, $token);
                if ($response && $response->getStatusCode() == 200) {
                    $body = json_decode($response->getBody()->getContents(), true);
                    log_sent_watts_message($mobile, 'wedding_data_v11_ar_', $body['messages'][0]['id'] ?? null, $user_event?->name, $phone_numer_id);
                }
            } catch (\Throwable $e) {
                Log::error("handleContactActions no-congrato error: " . $e->getMessage());
            }
        }

        // عند الرد بـ "نعم" على رسالة التهنئة (أو الاعتذار) يتم إرسال طلب كتابة الرسالة
        if (in_array($status, ['yes-congrato', 'yes-apologize', 'yes'])) {
            try {
                $writeMsg = "اكتب رسالتك الآن وسنقوم بإيصالها لصاحب المناسبة ✍️";
                $response = WhatsAppFreeMessageService::sendText($mobile, $writeMsg, $phone_numer_id, $token);
                if ($response && $response->getStatusCode() == 200) {
                    $body = json_decode($response->getBody()->getContents(), true);
                    log_sent_watts_message($mobile, 'wedding_data_v16_ar', $body['messages'][0]['id'] ?? null, $user_event?->name, $phone_numer_id);
                }
            } catch (\Throwable $e) {
                Log::error("handleContactActions yes-congrato error: " . $e->getMessage());
            }
        }

        // تحديد الأعداد بالأرقام (1 إلى 10)
        if ($user_event && in_array((string)$status, array_map('strval', range(1, 10)))) {
            $this->confirmAttendanceAndSendQrLink(
                $user_event,
                $user_event->event,
                (int)$status,
                $mobile,
                $phone_numer_id,
                $token
            );
        }
    }

    /**
     * تأكيد حضور الضيف، توليد صورة الباركود في الخلفية، وإرسال رسالة رسمية بزر رابط الباركود
     */
    private function confirmAttendanceAndSendQrLink(
        EventUsers $user_event,
        ?Events $event,
        int $usersCount,
        string $to,
        ?string $phone_numer_id,
        ?string $token
    ): void {
        if (empty($user_event->code)) {
            $user_event->code = EventUsers::generateUniqueCode();
        }

        $user_event->update([
            'accept_count' => $usersCount,
            'is_accepted'  => 'yes',
            'confirmed_at' => now(),
            'status'       => 'attend',
            'code'         => $user_event->code,
        ]);

        EventUserActions::updateOrCreate(
            ['event_id' => $user_event->event_id, 'event_user_id' => $user_event->id, 'action' => 'accept_event'],
            ['mobile' => $user_event->mobile, 'users_count' => $usersCount]
        );

        $this->createNotification($user_event, 'accept_event');

        if ($event?->showing_qr === 'yes') {
            // توليد صورة الباركود وحفظها في جدول qr_code في الخلفية
            GenerateEventUserQrJob::dispatchInBackground($user_event->id);

            $eventDetailsUrl = 'https://www.mazoominvitations.com/event-details/' . $user_event->code;

            try {
                $response = WhatsAppFreeMessageService::sendQrLinkMessage(
                    $to,
                    $eventDetailsUrl,
                    $usersCount,
                    $user_event->name,
                    $event->title,
                    $phone_numer_id,
                    $token
                );

                if ($response && $response->getStatusCode() == 200) {
                    $body = json_decode($response->getBody()->getContents(), true);
                    $qrMessageId = $body['messages'][0]['id'] ?? null;
                    if (!empty($qrMessageId)) {
                        $user_event->update(['qr_sent' => 'yes']);
                        log_sent_watts_message($to, 'qr_event_details_link', $qrMessageId, $user_event->name, $phone_numer_id);
                        EventUserLogs::create([
                            'log' => "تم ارسال رابط بطاقة الدخول والباركود: {$eventDetailsUrl}",
                            'event_id' => $user_event->event_id,
                            'event_user_id' => $user_event->id,
                            'message_id' => $user_event->message_id,
                            'status' => 'attend',
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                Log::error("Send QR event-details CTA link error: " . $e->getMessage());
            }
        } else {
            try {
                $response2 = WhatsAppFreeMessageService::sendCongratulationPromptMessage($to, $phone_numer_id, $token);
                if ($response2 && $response2->getStatusCode() == 200) {
                    $body2 = json_decode($response2->getBody()->getContents(), true);
                    log_sent_watts_message($to, 'send_congratulation_ar_new', $body2['messages'][0]['id'] ?? null, $user_event->name, $phone_numer_id);
                }
            } catch (\Throwable $e) {
                Log::error("Send congratulation prompt error: " . $e->getMessage());
            }
        }
    } 

    public function sendMessage(Request $request)
    {
        // 1. التحقق من البيانات القادمة من الموقع
        
        $validator = Validator::make($request->all(), [
            'phone'   => 'required',
            'phone_numer_id'   => 'required|exists:new_settings,id',
            'message' => 'required|string', 
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        } 

        $new_setting = NewSetting::
        where("id", $request->phone_numer_id)
        ->first();
        $settings = Setting::first();
        $phone_numer_id = $new_setting->phone_numer_id;
        $watts_token = $settings->access_token;
        $customerPhone = $request->phone;
        $messageText = $request->message;

        // 2. إرسال الرسالة إلى Meta WhatsApp API
        $response = Http::withToken($watts_token)
            ->post('https://graph.facebook.com/v19.0/' . $phone_numer_id . '/messages', [
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => $customerPhone,
                'type'              => 'text',
                'text'              => [
                    'preview_url' => false,
                    'body'        => $messageText
                ]
            ]);

        // 3. التعامل مع الرد من Meta
        if ($response->successful()) {
            // استخراج ID الرسالة من رد ميتا (أو إنشاء واحد عشوائي احتياطياً)
            $messageId = $response->json()['messages'][0]['id'] ?? 'sent_' . uniqid();

            // حفظ الرسالة في قاعدة البيانات لظهورها في الشات
            $message = WattsChatModel::create([
                'phone'         => $customerPhone,
                'name'          => 'Admin', // أو اسم الموظف الحالي
                'message'       => $messageText,
                'is_sent_by_me' => true,    // مهم جداً لتمييز إنك المُرسل
                'message_id'    => $messageId,
                "from"          => $request->from,
                "phone_numer_id" => $new_setting->phone_numer_id,
            ]);

            // إطلاق الـ Event عشان الشات يتحدث في الـ Frontend (Real-time)
            WattsChatEvent::dispatch($message);

            return response()->json(['status' => 'success', 'data' => $message], 200);
        }

        // في حالة وجود خطأ من ميتا (مثل الرقم غير صحيح أو خارج نافذة الـ 24 ساعة)
        return response()->json([
            'status' => 'error', 
            'error'  => $response->json()
        ], 400);
    }



	/*
    public function webhook_v1(Request $request)
    {

        $setting = Setting::first();

        $setting->update([
         'en_description' => 'good boy'
        ]);

        DB::table('setting')->update([ 'en_description' => 'good boy v5']);

        $data = $request->hub_challenge;
        return $data;
    }
    */


  	/*
  	public function new_webhook_v1(Request $request)
    {

        $hub1 = $request->query('hub');
        $hub2 = $request->hub_challenge;

      	$data = $hub1 != null ? $hub1 : $hub2;

        return response($data, 200);


        $verifyToken = env('WHATSAPP_VERIFY_TOKEN');


        $mode      = $hub['mode'] ?? null;
        $token     = $hub['verify_token'] ?? null;
        $challenge = $hub['challenge'] ?? null;

      	//dd($mode,$token,$challenge);

        if ($mode === 'subscribe' && $token === $verifyToken) {
            return response($challenge, 200);
        }



        return response('Forbidden', 403);
    }
	*/


  	// للـ verification من Meta
    public function new_webhook_v1(Request $request)
    {

      	info('new_webhook_v1');

        $mode = $request->input('hub_mode');
        $token = $request->input('hub_verify_token');
        $challenge = $request->input('hub_challenge');

        // ضع token خاص بك
        $verifyToken = 123456789;
        $verifyToken = env('WHATSAPP_VERIFY_TOKEN');

        if ($mode === 'subscribe' && $token === $verifyToken) {
            Log::info('Webhook verified successfully');
            return response($challenge, 200)
                ->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }






    public function webhook_post(Request $request)
    {

      	info('post webhook_post');
        info($request->all());


        $setting = Setting::first();

        $data = $request->all();

        $log = Logs::create([
            'log' => json_encode($data),
            'type' => gettype($data)
        ]);


        if($data != null && gettype($data) == 'array' && array_key_exists("entry", $data) && count($data['entry']) >= 0 &&
           array_key_exists("changes", $data['entry'][0]) && count($data['entry'][0]['changes']) >= 0 &&
           array_key_exists("value", $data['entry'][0]['changes'][0]) && array_key_exists("statuses", $data['entry'][0]['changes'][0]['value']) &&
           count($data['entry'][0]['changes'][0]['value']['statuses']) >= 0 && array_key_exists("id", $data['entry'][0]['changes'][0]['value']['statuses'][0]) &&
           array_key_exists("status", $data['entry'][0]['changes'][0]['value']['statuses'][0])) {

            $message_id = $data['entry'][0]['changes'][0]['value']['statuses'][0]['id'];
            $status =     $data['entry'][0]['changes'][0]['value']['statuses'][0]['status'];

             $check_user_event = EventUsers::where('message_id', $message_id)->first();

            $log->update([
              	'event_user_id' => $check_user_event != null ? $check_user_event->id : 0,
                'event_id' => $check_user_event != null ? $check_user_event->event_id : 0,
                'message_id' => $message_id
            ]);

          	$error_title = null;
          	$error_details = null;

          	if($status == 'failed') {

                if(array_key_exists("errors", $data['entry'][0]['changes'][0]['value']['statuses'][0]) && array_key_exists("title", $data['entry'][0]['changes'][0]['value']['statuses'][0]['errors'][0]) && array_key_exists("error_data", $data['entry'][0]['changes'][0]['value']['statuses'][0]['errors'][0]) ) {

                  	$error_title = $data['entry'][0]['changes'][0]['value']['statuses'][0]['errors'][0]['title'];
          			$error_details = $data['entry'][0]['changes'][0]['value']['statuses'][0]['errors'][0]['error_data']['details'];

                }
            }

          	$events_users = EventUsers::where('message_id', $message_id)->get();
            $chatRecordLegacy = WattsChatModel::where('message_id', $message_id)->first();
            $isReminderLegacy = EventUserStatusGuardService::isReminderTemplate($chatRecordLegacy?->template_name);
            $shouldUpdateLegacyStatus = EventUserStatusGuardService::shouldUpdateEventUserFromWebhookStatus($chatRecordLegacy?->template_name);

            if ($shouldUpdateLegacyStatus) {
                foreach($events_users as $user_event) {
                    $legacyUpdateData = [ 'log' => json_encode($data) ];
                    if (EventUserStatusGuardService::canApplyDeliveryStatus($user_event->status, $status)) {
                        $legacyUpdateData['status'] = $status;
                    }
                    if($status == 'delivered') {
                        $legacyUpdateData['is_delivered'] = 'yes';
                    }
                    if($status == 'read') {
                        $legacyUpdateData['is_read'] = 'yes';
                    }
                    if($status == 'failed') {
                        $legacyUpdateData['is_delivered'] = null;
                    }

                    $user_event->update($legacyUpdateData);

                    EventUserLogs::create([
                        'log' => json_encode($data),
                        'event_id' => $user_event->event_id,
                        'event_user_id' => $user_event->id,
                        'message_id' => $message_id,
                        'status' => $status,
                        'error_title' => $error_title,
                        'error_details' => $error_details,
                    ]);
                }
            } elseif ($isReminderLegacy) {
                $reminderUser = $check_user_event ?: ($chatRecordLegacy && $chatRecordLegacy->event_user_id ? EventUsers::find($chatRecordLegacy->event_user_id) : null);
                if ($reminderUser) {
                    if ($status == 'delivered' || $status == 'read') {
                        $reminderUser->update([ 'remember' => 1 ]);
                    } elseif ($status == 'failed') {
                        $reminderUser->update([ 'remember' => 0 ]);
                    }
                }
            }


            Parking::where('message_id', $message_id)->update([
               'status' => $status
            ]);

        } elseif($data != null && gettype($data) == 'array' && array_key_exists("entry", $data) && count($data['entry']) >= 0 &&
           array_key_exists("changes", $data['entry'][0]) && count($data['entry'][0]['changes']) >= 0 &&
           array_key_exists("value", $data['entry'][0]['changes'][0]) && array_key_exists("messages", $data['entry'][0]['changes'][0]['value']) &&
           count($data['entry'][0]['changes'][0]['value']['messages']) >= 0 && array_key_exists("context", $data['entry'][0]['changes'][0]['value']['messages'][0]) &&
           array_key_exists("id", $data['entry'][0]['changes'][0]['value']['messages'][0]['context']) && array_key_exists("button", $data['entry'][0]['changes'][0]['value']['messages'][0]) &&
           array_key_exists("payload", $data['entry'][0]['changes'][0]['value']['messages'][0]['button'])) {


            $message_id = $data['entry'][0]['changes'][0]['value']['messages'][0]['context']['id'];
            $status =    $data['entry'][0]['changes'][0]['value']['messages'][0]['button']['payload'];

            $log->update([ 'message_id' => $message_id ]);

            $user_event = EventUsers::where('message_id', $message_id)->first();

            if($user_event != null) {

                $user_event->update([
                	'log' => json_encode($data)
                ]);


                EventUserLogs::create([
                	'log' => json_encode($data),
                  	'event_id' => $user_event->event_id,
                    'event_user_id' => $user_event->id,
                    'message_id' => $message_id,
                    'status' => $status,
                ]);

                $event = Events::find($user_event->event_id);

                if($status == 'delivered') {
                	$user_event->update([ 'is_delivered' => 'yes'  ]);
                }

                if($status == 'attend' && $event != null && $event->showing_qr == 'yes') {

                   $user_event->update([ 'is_accepted' => 'yes'  ]);

                    $uu_id = $this->unique_uu_id();
                    $bg = 'qr-image-v9.jpg';

                    $image_name = $uu_id . '-test-qr.png';

                    Qr_Code::create([
                       'event_user_id' => $user_event->id,
                       'event_id' => $user_event->event_id,
                       'qr' => $image_name,
                       'uu_id' => $uu_id,
                       'counter' => 0
                    ]);

                    $link = asset('scan-qr/' . $uu_id);
                    $qr_code_path = 'qr_code/' . $image_name;
                    QrCode::size(900)->format('png')->generate($link, $qr_code_path);

                    Image::make($bg)->insert($qr_code_path, 'right', 60, 500)->widen(700)->save($qr_code_path, 100);

                    $destination = public_path($qr_code_path);

                    $new_img = Image::make($destination);

                    $new_img->text($user_event->users_count, 170, 645, function ($font) {
                        $font->file(public_path('font/OpenSans-Italic.ttf'));
                        $font->size(40);
                        $font->color('#fff');
                    });

                    $new_img->save($destination);

                    $image_url = asset($qr_code_path);

                    //$code = $user_event->mobile_code->code;
                    //$mobile = substr($user_event->mobile, 1);
                    $mobile = $user_event->mobile;

                    //$to = $code.$mobile;
                    //$to = $user_event->mobile;
                    $to = $mobile;

                    $template_name = 'wedding_data_v2_ar';
                    $language = 'ar';
                    $user_name = $user_event->name;

                    $token          = get_whats_setting($event)['token'];
                    $sender_id      = get_whats_setting($event)['sender_id'];
                    $phone_numer_id = get_whats_setting($event)['sender_id'];

                    $response = SendTemplateV2($to, $template_name, $language, $image_url, $user_name, $phone_numer_id, $token);

                  	if ($response != null && $response->getStatusCode() == 200) {

                      $user_event->update([ 'qr_sent' => 'yes'  ]);

                      EventUserLogs::create([
                          'log' => "تم ارسال ال QR Code",
                          'event_id' => $user_event->event_id,
                          'event_user_id' => $user_event->id,
                          'message_id' => $message_id,
                          'status' => $status,
                          'error_title' => null,
                          'error_details' => null,
                      ]);
                    }

                  	$template_name2 = 'send_congratulation_ar_new';

                    $response2 = SendTemplateV9($to,$template_name2,$language,$phone_numer_id,$token);

                } elseif($status == 'attend' && $event != null && $event->showing_qr != 'yes') {

                  	$user_event->update([ 'is_accepted' => 'yes'  ]);

                    $mobile = $user_event->mobile;

                    $to = $mobile;

                    $language = 'ar';
                    $user_name = $user_event->name;

                    $token          = get_whats_setting($event)['token'];
                    $sender_id      = get_whats_setting($event)['sender_id'];
                    $phone_numer_id = get_whats_setting($event)['sender_id'];

                  	$template_name2 = 'send_congratulation_ar_new';

                    $response2 = SendTemplateV9($to,$template_name2,$language,$phone_numer_id,$token);

                }


                if($status == 'not-attend' && $event != null) {

                    Qr_Code::where('event_user_id', $user_event->id)->delete();

                    $user_event->update([ 'scan' => null , 'scan_at' => null, 'is_refused' => 'yes','is_accepted' => 'no'  ]);

                    $mobile = $user_event->mobile;

                    $to = $mobile;

                    $template_name = 'wedding_data_v3_ar';
                    $language = 'ar';


                    // $phone_numer_id = $setting->sa_phone_numer_id;
                    // $token = $setting->sa_access_token;

                    $token          = get_whats_setting($event)['token'];
                    $sender_id      = get_whats_setting($event)['sender_id'];
                    $phone_numer_id = get_whats_setting($event)['sender_id'];

                    $response = SendTemplateV4($to, $template_name, $language, $phone_numer_id, $token);

                }

                if($status == 'location' && $event != null) {

                    $mobile = $user_event->mobile;

                    $to = $mobile;

                    $template_name = 'wedding_data_v7_ar';
                    $language = 'ar';
                    $user_name = $user_event->name;
                    $location = '?q=' . $event->lat . ',' . $event->long;

                    $token          = get_whats_setting($event)['token'];
                    $sender_id      = get_whats_setting($event)['sender_id'];
                    $phone_numer_id = get_whats_setting($event)['sender_id'];

                    $response = SendTemplateV3($to, $template_name, $language, $user_name, $location, $phone_numer_id, $token);

                }


                if($status == 'date' && $event != null) {

                    $mobile = $user_event->mobile;
                    $to = $mobile;

                    $template_name = 'wedding_data_v9_ar';
                    $language = 'ar';

                    $date = $event->date;

                    $token          = get_whats_setting($event)['token'];
                    $sender_id      = get_whats_setting($event)['sender_id'];
                    $phone_numer_id = get_whats_setting($event)['sender_id'];

                    $response = SendTemplateV7($to, $template_name, $language, $date, $phone_numer_id, $token);

                }

                ////////////////////////////////////////////////////////////////
                if($status != 'location') {
                    $user_event->update([
                       'status' => $status
                    ]);
                } else {
                    $user_event->update([
                       'get_location' => 'yes'
                    ]);
                }
                ////////////////////////////////////////////////////////////////

            }

            /* ************************************************************ */

            $parking = Parking::where('message_id', $message_id)->first();

            if($parking != null) {

                if($status == 'send-car') {

                    $mobile = $parking->mobile;
                    $to = $mobile;

                    $template_name = 'car_msg2';
                    $language = 'ar';

                    $phone_numer_id = $setting->sa_phone_numer_id;
                    $token = $setting->sa_access_token;

                    $response = SendCarTemplateV2($to, $template_name, $language, $phone_numer_id, $token);

                    if ($response != null && $response->getStatusCode() == 200) {
                        $parking->update(['parking_status' => 'leaving']);
                    }
                }


            }

            /* ****************************************************************************************** */

            if(array_key_exists("wa_id", $data['entry'][0]['changes'][0]['value']['contacts'][0]) && $status == 'no') {

                $mobile = $data['entry'][0]['changes'][0]['value']['contacts'][0]['wa_id'];

                $to = $mobile;

                $template_name = 'wedding_danewta_v10_ar_new';
                $language = 'ar';


                // $phone_numer_id = $setting->sa_phone_numer_id;
                // $token = $setting->sa_access_token;



                $whatsapp = '201008478014';

                //$response = SendTemplateV5($to,$template_name,$language,$whatsapp,$phone_numer_id,$token);
                $response = SendTemplateV8($to, $template_name, $language, $phone_numer_id, $token);
            }


          	/* ****************************************************************************************** */

            if(array_key_exists("wa_id", $data['entry'][0]['changes'][0]['value']['contacts'][0]) && $status == 'no-congrato') {

                $mobile = $data['entry'][0]['changes'][0]['value']['contacts'][0]['wa_id'];

                $to = $mobile;

                $template_name = 'wedding_danewta_v10_ar_new';
                $language = 'ar';


                $phone_numer_id = $setting->sa_phone_numer_id;
                $token = $setting->sa_access_token;

                $whatsapp = '201008478014';

                //$response = SendTemplateV5($to,$template_name,$language,$whatsapp,$phone_numer_id,$token);
                $response = SendTemplateV8($to, $template_name, $language, $phone_numer_id, $token);
            }


            /* ****************************************************************************************** */

            if(array_key_exists("wa_id", $data['entry'][0]['changes'][0]['value']['contacts'][0]) && $status == 'yes') {

                $mobile = $data['entry'][0]['changes'][0]['value']['contacts'][0]['wa_id'];

                $to = $mobile;

                $template_name = 'wedding_data_v16_ar';
                $language = 'ar';


                // $phone_numer_id = $setting->sa_phone_numer_id;
                // $token = $setting->sa_access_token;

                $user_event = EventUsers::whereHas('event',function($event) { $event->whereIn('is_open',['yes','current']); })->where('mobile',$mobile)->orderBy('id','desc')->first();

                $event = $user_event->event;

                $token          = get_whats_setting($event)['token'];
                $sender_id      = get_whats_setting($event)['sender_id'];
                $phone_numer_id = get_whats_setting($event)['sender_id'];

                $whatsapp = '201008478014';

                $response = SendTemplateV5($to, $template_name, $language, $whatsapp, $phone_numer_id, $token);
            }

          	/* ****************************************************************************************** */

            if(array_key_exists("wa_id", $data['entry'][0]['changes'][0]['value']['contacts'][0]) && $status == 'yes-congrato') {

                $mobile = $data['entry'][0]['changes'][0]['value']['contacts'][0]['wa_id'];

                $to = $mobile;

                $template_name = 'wedding_data_v16_ar';
                $language = 'ar';


                // $phone_numer_id = $setting->sa_phone_numer_id;
                // $token = $setting->sa_access_token;

                $user_event = EventUsers::whereHas('event',function($event) { $event->whereIn('is_open',['yes','current']); })->where('mobile',$mobile)->orderBy('id','desc')->first();

                $event = $user_event->event;

                $token          = get_whats_setting($event)['token'];
                $sender_id      = get_whats_setting($event)['sender_id'];
                $phone_numer_id = get_whats_setting($event)['sender_id'];

                $whatsapp = '201008478014';

                $response = SendTemplateV5($to, $template_name, $language, $whatsapp, $phone_numer_id, $token);
            }


            /* ****************************************************************************************** */



        } elseif($data != null && gettype($data) == 'array' && array_key_exists("entry", $data) && count($data['entry']) >= 0 &&
           array_key_exists("changes", $data['entry'][0]) && count($data['entry'][0]['changes']) >= 0 &&
           array_key_exists("value", $data['entry'][0]['changes'][0]) && array_key_exists("messages", $data['entry'][0]['changes'][0]['value']) &&
           count($data['entry'][0]['changes'][0]['value']['messages']) >= 0) {


            if(array_key_exists("text", $data['entry'][0]['changes'][0]['value']['messages'][0])
             && array_key_exists("from", $data['entry'][0]['changes'][0]['value']['messages'][0])) {

                $mobile = $data['entry'][0]['changes'][0]['value']['messages'][0]['from'];
                $txt_msg = $data['entry'][0]['changes'][0]['value']['messages'][0]['text']['body'];


                $to = $mobile;

                $template_name = 'wedding_data_v5_ar';
                $language = 'ar';


                // $phone_numer_id = $setting->sa_phone_numer_id;
                // $token = $setting->sa_access_token;

                $user_event = EventUsers::whereHas('event',function($event) { $event->whereIn('is_open',['yes','current']); })->where('mobile',$mobile)->orderBy('id','desc')->first();

                $event = $user_event->event;

                $token          = get_whats_setting($event)['token'];
                $sender_id      = get_whats_setting($event)['sender_id'];
                $phone_numer_id = get_whats_setting($event)['sender_id'];

                $whatsapp = '201008478014';

                $response = SendTemplateV5($to, $template_name, $language, $whatsapp, $phone_numer_id, $token);

                if ($response != null && $response->getStatusCode() == 200) {

                    $event_user = EventUsers::where(function($q) use($mobile) {

                    	$q->where('mobile', $mobile)->orWhere('mobile', '+'.$mobile);

                    })->orderBy('id', 'desc')->first();

                  	if($event_user != null && $event_user->status == 'attend') {

                      	CongratulationMessages::create([
                          'event_id' => $event_user != null ? $event_user->event_id : 0,
                          'event_user_id' => $event_user != null ? $event_user->id : 0,
                          'name' => $event_user != null ? $event_user->name : '',
                          'mobile' => $mobile,
                          'message' => $txt_msg
                        ]);

                    } else {

                      EventMessages::create([
                        'event_id' => $event_user != null ? $event_user->event_id : 0,
                        'event_user_id' => $event_user != null ? $event_user->id : 0,
                        'name' => $event_user != null ? $event_user->name : '',
                        'mobile' => $mobile,
                        'message' => $txt_msg
                      ]);

                    }

                }


            }


        }





    }










    public function webhook_v2(Request $request)
    {

		info('webhook_v2 is working');


        $setting = Setting::first();

        //$data = json_encode($request->all());

        $setting->update([
           'en_description' => 'ok2'
        ]);

        DB::table('setting')->update([ 'en_description' => 'ok2']);



    }

    public function webhook_v3(Request $request)
    {

		info('webhook_v3 is working');

        $setting = Setting::first();

        //$data = json_encode($request->all());

        $setting->update([
           'en_description' => 'ok3'
        ]);

        DB::table('setting')->update([ 'en_description' => 'ok3']);

    }




    private function unique_uu_id()
    {
        return app(QrCodeGeneratorService::class)->uniqueUuId();
    }

    private function update_qr($event, $uu_id, $user_event, $image_name)
    {
        return app(QrCodeGeneratorService::class)->renderQrImage($event, $uu_id, $user_event, $image_name);
    }


    private function hexToRgb(string $hex): array
    {
        $hex = str_replace('#', '', $hex);

        if (strlen($hex) === 3) {
            $r = hexdec(str_repeat(substr($hex, 0, 1), 2));
            $g = hexdec(str_repeat(substr($hex, 1, 1), 2));
            $b = hexdec(str_repeat(substr($hex, 2, 1), 2));
        } else {
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
        }

        return [$r, $g, $b];
    }


    private function accept_data($data, $user_event) {
        try {
            if (isset($data['entry'][0]['changes'][0]['value']['messages'][0]['interactive']['nfm_reply']['response_json'])) {
                $users_count = 0;
                $response_json = json_decode($data['entry'][0]['changes'][0]['value']['messages'][0]['interactive']['nfm_reply']['response_json'], true);
                
                // إحنا هنا بنسحب القيمة بناءً على اسم الحقل في الـ Flow (screen_0___0)
                // لو إنت مغير الاسم في الـ Flow JSON تأكد إنه مطابق هنا
                $flow_id = $response_json['screen_0___0'] ?? '0_0'; 
                
                // بنعمل Extract للرقم من الـ ID (مثلاً لو الـ ID هو 0_3 هياخد رقم 3)
                $count_parts = explode('_', $flow_id);
                $users_count = (int) end($count_parts);
                // الآن تحديث الجزء اللي كان معمول له Comment
                $event_action = EventUserActions::where("event_id", $user_event->event_id)
                    ->where("event_user_id", $user_event->id)
                    ->where('action', 'accept_event')
                    ->first();

                if ($event_action) {
                    // تحديث السجل الموجود
                    $event_action->users_count = $users_count;
                    $event_action->save();
                } else {
                    // إنشاء سجل جديد
                    EventUserActions::create([
                        'event_id' => $user_event->event_id,
                        'event_user_id' => $user_event->id,
                        'mobile' => $user_event->mobile,
                        'action' => 'accept_event',
                        'users_count' => $users_count,
                        'msg' => null
                    ]);
                }
            }
        } catch (\Throwable $th) { 
        }
    }

}

