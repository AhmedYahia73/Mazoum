<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsApp\WaWebService;
use Illuminate\Http\Request;

class WaWebWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $expectedSecret = (string) config('services.wa_web.secret', '');
        if ($expectedSecret !== '') {
            $provided = (string) $request->header('X-WA-SECRET', '');
            if (!hash_equals($expectedSecret, $provided)) {
                return response()->json(['status' => false, 'message' => 'Unauthorized'], 401);
            }
        }

        $sessionKey = (string) $request->input('session_key', '');
        $event = (string) $request->input('event', '');
        $payload = (array) $request->input('payload', []);

        if ($sessionKey === '' || $event === '') {
            return response()->json(['status' => false, 'message' => 'Invalid payload'], 400);
        }

        WaWebService::handleWebhook($sessionKey, $event, $payload);

        return response()->json(['status' => true]);
    }
}
