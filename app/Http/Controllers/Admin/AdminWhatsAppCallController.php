<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewSetting;
use App\Services\WhatsApp\WhatsAppCallingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminWhatsAppCallController extends Controller
{
    /**
     * Check Meta call permission for a WhatsApp user.
     * GET /admin/whatsapp_call/permission?phone=...&phone_numer_id=...
     */
    public function checkPermission(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'phone_numer_id' => 'required|exists:new_settings,id',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $setting = NewSetting::with('country')->findOrFail($request->phone_numer_id);
        $result = WhatsAppCallingService::checkCallPermission($setting, $request->phone);

        return response()->json($result, $result['status'] ? 200 : $result['http_code']);
    }

    /**
     * Enable/configure WhatsApp Calling on the selected phone_numer_id.
     * POST /admin/whatsapp_call/enable
     */
    public function enableCalling(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone_numer_id' => 'required|exists:new_settings,id',
            'status' => 'sometimes|in:ENABLED,DISABLED',
            'call_icon_visibility' => 'sometimes|in:DEFAULT,DISABLE_ALL',
            'callback_permission_status' => 'sometimes|in:ENABLED,DISABLED',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $setting = NewSetting::with('country')->findOrFail($request->phone_numer_id);
        $config = array_filter([
            'status' => $request->input('status'),
            'call_icon_visibility' => $request->input('call_icon_visibility'),
            'callback_permission_status' => $request->input('callback_permission_status'),
        ]);

        $result = WhatsAppCallingService::enableCalling($setting, $config);

        return response()->json($result, $result['status'] ? 200 : $result['http_code']);
    }

    /**
     * Send a call permission request template to a WhatsApp user.
     * POST /admin/whatsapp_call/request_permission
     */
    public function requestPermission(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'phone_numer_id' => 'required|exists:new_settings,id',
            'template_name' => 'required|string',
            'language' => 'sometimes|string',
            'components' => 'sometimes|array',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $setting = NewSetting::with('country')->findOrFail($request->phone_numer_id);
        $result = WhatsAppCallingService::sendCallPermissionRequest(
            $setting,
            $request->phone,
            $request->template_name,
            $request->input('language', 'ar'),
            $request->input('components', [])
        );

        return response()->json($result, $result['status'] ? 200 : $result['http_code']);
    }

    /**
     * Initiate an outbound WhatsApp call via Meta Calling API.
     * POST /admin/whatsapp_call/connect
     */
    public function connect(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'phone_numer_id' => 'required|exists:new_settings,id',
            'session' => 'sometimes|array',
            'session.sdp_type' => 'required_with:session|in:offer,answer',
            'session.sdp' => 'required_with:session|string',
            'call_id' => 'sometimes|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $setting = NewSetting::with('country')->findOrFail($request->phone_numer_id);
        $result = WhatsAppCallingService::connectCall(
            $setting,
            $request->phone,
            $request->input('session'),
            $request->input('call_id')
        );

        return response()->json($result, $result['status'] ? 200 : $result['http_code']);
    }

    /**
     * Manage an existing call (pre_accept, accept, reject, terminate).
     * POST /admin/whatsapp_call/action
     */
    public function action(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone_numer_id' => 'required|exists:new_settings,id',
            'call_id' => 'required|string',
            'action' => 'required|in:pre_accept,accept,reject,terminate',
            'session' => 'sometimes|array',
            'session.sdp_type' => 'required_with:session|in:offer,answer',
            'session.sdp' => 'required_with:session|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $setting = NewSetting::with('country')->findOrFail($request->phone_numer_id);
        $result = WhatsAppCallingService::callAction(
            $setting,
            $request->call_id,
            $request->action,
            $request->input('session')
        );

        return response()->json($result, $result['status'] ? 200 : $result['http_code']);
    }
}
