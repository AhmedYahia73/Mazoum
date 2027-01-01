<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WaWebSession;
use App\Services\WhatsApp\WaWebService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminWaWebController extends Controller
{
    public function sessions()
    {
        $sessions = WaWebSession::orderByDesc('updated_at')->get();
        return response()->json(['status' => true, 'data' => $sessions]);
    }

    public function start(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'session_key' => 'required|alpha_dash|max:100',
            'phone' => 'nullable|string|max:30',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $result = WaWebService::startSession($request->session_key, auth()->id(), $request->input('phone'));
        return response()->json($result, $result['status'] ? 200 : ($result['http_code'] ?: 500));
    }

    public function pairingCode(Request $request, $sessionKey)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string|max:30',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $result = WaWebService::requestPairingCode($sessionKey, $request->phone, auth()->id());
        return response()->json($result, $result['status'] ? 200 : ($result['http_code'] ?: 400));
    }

    public function status($sessionKey)
    {
        $result = WaWebService::getStatus($sessionKey);
        return response()->json($result, $result['status'] ? 200 : ($result['http_code'] ?: 500));
    }

    public function logout($sessionKey)
    {
        $result = WaWebService::logout($sessionKey);
        return response()->json($result, $result['status'] ? 200 : ($result['http_code'] ?: 500));
    }

    public function destroy($sessionKey)
    {
        $result = WaWebService::deleteSession($sessionKey);
        return response()->json($result, $result['status'] ? 200 : ($result['http_code'] ?: 500));
    }

    public function chats($sessionKey)
    {
        $result = WaWebService::getChats($sessionKey);
        return response()->json($result, 200);
    }

    public function messages(Request $request, $sessionKey, $jid)
    {
        $limit = (int) $request->query('limit', 50);
        $result = WaWebService::getMessages($sessionKey, $jid, $limit);
        return response()->json($result, 200);
    }

    public function send(Request $request, $sessionKey)
    {
        $validator = Validator::make($request->all(), [
            'to' => 'required|string',
            'type' => 'sometimes|in:text,image,video,document,audio',
            'text' => 'required_if:type,text|nullable|string',
            'media_url' => 'nullable|url',
            'file' => 'nullable|file|max:25600',
            'caption' => 'nullable|string',
            'file_name' => 'nullable|string',
            'ptt' => 'sometimes|boolean',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $type = $request->input('type', 'text');
        $mediaUrl = (string) $request->input('media_url', '');
        $fileName = (string) $request->input('file_name', '');
        $mimeType = (string) $request->input('mimetype', '');

        if ($request->hasFile('file')) {
            $uploaded = $request->file('file');
            $ext = $uploaded->getClientOriginalExtension() ?: $uploaded->extension() ?: 'bin';
            if ($mimeType === '') {
                $mimeType = (string) ($uploaded->getMimeType() ?: '');
            }
            $storedName = uniqid('wa_', true) . '.' . $ext;
            $targetDir = public_path('uploads/wa_web');
            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }
            $uploaded->move($targetDir, $storedName);
            $mediaUrl = asset('uploads/wa_web/' . $storedName);
            if ($fileName === '') {
                $fileName = $uploaded->getClientOriginalName();
            }
        }

        if (in_array($type, ['image', 'video', 'document', 'audio'], true) && $mediaUrl === '') {
            return response()->json([
                'errors' => ['file' => ['Either file or media_url is required for media messages.']],
            ], 400);
        }

        $result = WaWebService::sendMessage($sessionKey, [
            'to' => $request->to,
            'type' => $type,
            'text' => $request->input('text', ''),
            'mediaUrl' => $mediaUrl,
            'caption' => $request->input('caption', ''),
            'fileName' => $fileName,
            'mimeType' => $mimeType,
            'ptt' => $request->boolean('ptt', true),
        ]);

        return response()->json($result, $result['status'] ? 200 : ($result['http_code'] ?: 400));
    }

    public function callLink(Request $request, $sessionKey)
    {
        $validator = Validator::make($request->all(), [
            'to' => 'nullable|string|max:150',
            'type' => 'sometimes|in:audio,video',
            'message' => 'nullable|string|max:1000',
            'send' => 'sometimes|boolean',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }
        if ($request->boolean('send', true) && !$request->filled('to')) {
            return response()->json(['errors' => ['to' => ['The to field is required when send is true.']]], 400);
        }

        $result = WaWebService::createCallLink($sessionKey, [
            'to' => (string) $request->input('to', ''),
            'type' => $request->input('type', 'audio'),
            'message' => (string) $request->input('message', ''),
            'send' => $request->boolean('send', true),
        ]);

        return response()->json($result, $result['status'] ? 200 : ($result['http_code'] ?: 400));
    }

    public function rejectCall(Request $request, $sessionKey)
    {
        $validator = Validator::make($request->all(), [
            'call_id' => 'required|string',
            'call_from' => 'required|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $result = WaWebService::rejectCall($sessionKey, $request->call_id, $request->call_from);
        return response()->json($result, $result['status'] ? 200 : ($result['http_code'] ?: 400));
    }
}
