<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WattsChat;
use App\Models\NewSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class AdminWattsChatController extends Controller
{

    public function index(Request $request){
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'phone_numer_id' => 'required|exists:new_settings,id',
        ]); 
        if ($validator->fails()) { // if Validate Make Error Return Message Error
            return response()->json([
                'errors' => $validator->errors(),
            ],400);
        }

        $setting = NewSetting::find($request->phone_numer_id);
        $phone = preg_replace('/[^0-9]/', '', $request->phone);
        $chatHistory = WattsChat::
        where('phone', $phone)
        ->where("phone_numer_id", $setting->phone_numer_id)
        ->orderBy('created_at', 'asc')
        ->get();

        return response()->json([
            'status' => 'success',
            'data' => $chatHistory
        ], 200);
    }

    /**
     * Parallel Meta-synced chat endpoint (returns messages with Meta webhook statuses, timestamps, templates, and errors).
     */
    public function metaChat(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'phone_numer_id' => 'required|exists:new_settings,id',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'errors' => $validator->errors(),
            ], 400);
        }

        $setting = NewSetting::find($request->phone_numer_id);
        $phone = preg_replace('/[^0-9]/', '', $request->phone);

        $messages = WattsChat::where('phone', $phone)
            ->where('phone_numer_id', $setting->phone_numer_id)
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function (WattsChat $msg) {
                $isSentByMe = (bool) $msg->is_sent_by_me;
                $messageType = $msg->message_type ?: (!empty($msg->template_name) ? 'template' : 'text');

                return [
                    'id' => $msg->id,
                    'message_id' => $msg->message_id,
                    'phone' => $msg->phone,
                    'name' => $msg->name,
                    'direction' => $isSentByMe ? 'outgoing' : 'incoming',
                    'is_sent_by_me' => $isSentByMe,
                    'message_type' => $messageType,
                    'message' => $msg->message,
                    'template_name' => $msg->template_name,
                    'status' => $msg->status,
                    'status_ar' => \App\Services\WhatsApp\MetaChatSyncService::statusLabelAr($msg->status, $isSentByMe),
                    'sent_at' => $msg->sent_at?->toDateTimeString(),
                    'delivered_at' => $msg->delivered_at?->toDateTimeString(),
                    'read_at' => $msg->read_at?->toDateTimeString(),
                    'failed_at' => $msg->failed_at?->toDateTimeString(),
                    'error_code' => $msg->error_code,
                    'error_message' => $msg->error_message,
                    'event_id' => $msg->event_id,
                    'event_user_id' => $msg->event_user_id,
                    'phone_numer_id' => $msg->phone_numer_id,
                    'meta_payload' => $msg->meta_payload ? json_decode($msg->meta_payload, true) : null,
                    'created_at' => $msg->created_at?->toDateTimeString(),
                    'updated_at' => $msg->updated_at?->toDateTimeString(),
                ];
            });

        return response()->json([
            'status' => 'success',
            'source' => 'meta_webhook_sync',
            'phone' => $phone,
            'phone_numer_id' => $setting->phone_numer_id,
            'data' => $messages,
        ], 200);
    }
    
    public function sendMessage(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'message' => 'required',
        ]); 
        if ($validator->fails()) { // if Validate Make Error Return Message Error
            return response()->json([
                'errors' => $validator->errors(),
            ],400);
        }  
        // 1. استلام الداتا من واجهة الشات بتاعتك
        $recipientPhone = $request->input('phone'); // رقم العميل (لازم بكود الدولة من غير + مثلا: 201xxxxxxxxx)
        $messageText = $request->input('message'); // محتوى الرسالة

        // 2. سحب بيانات ميتا من ملف الـ .env
        $phoneNumberId = env('WHATSAPP_PHONE_NUMBER_ID');
        $my_phone = env('MY_OFFICIAL_PHONE_NUMBER');
        $accessToken = env('WHATSAPP_ACCESS_TOKEN');

        // 3. إرسال الطلب لـ Meta Cloud API
        $response = Http::withToken($accessToken)
            ->post("https://graph.facebook.com/v19.0/{$phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipientPhone,
                'type' => 'text',
                'text' => [
                    'preview_url' => true, // عشان لو باعت لينك يظهرله Preview
                    'body' => $messageText
                ]
            ]);

        // 4. التعامل مع الرد من ميتا
        if ($response->successful()) {
            $metaResponse = $response->json();
            $messageId = $metaResponse['messages'][0]['id'] ?? null; // الـ ID بتاع الرسالة المرسلة

            $message = WattsChat::create([
                'phone' => $recipientPhone,
                'message' => $messageText,
                'is_sent_by_me' => true, // هنا هيتحفظ كـ outgoing لو إنت اللي بعته من الواتساب
                'message_id' => $messageId,
                "my_phone" => $my_phone,
                "phone_numer_id" => $phoneNumberId,
            ]);

            return response()->json([
                'status' => 'success', 
                'message' => 'تم إرسال الرسالة بنجاح',
                'message_id' => $messageId
            ]);
        }

        // في حالة حدوث خطأ (مثلاً الرقم غلط أو التوكن منتهي)
        return response()->json([
            'status' => 'error', 
            'error' => $response->json()
        ], $response->status());
    }
}
