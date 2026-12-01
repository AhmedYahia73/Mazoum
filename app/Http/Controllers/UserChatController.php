<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesChatActor;
use App\Models\UserCall;
use App\Services\UserCallService;
use App\Services\UserChat\UserChatFormatter;
use App\Services\UserChatService;
use App\Traits\GeneralTrait;
use App\Traits\imageTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Pusher\Pusher;
use Pusher\PusherException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class UserChatController extends Controller
{
    use GeneralTrait, imageTrait, ResolvesChatActor;

    protected $chatService;
    protected $callService;

    public function __construct(UserChatService $chatService, UserCallService $callService)
    {
        $this->chatService = $chatService;
        $this->callService = $callService;
    }

    protected function messagePayloadRules(bool $adminSide = false): array
    {
        $rules = [
            'client_msg_id' => ['nullable', 'string', 'max:64'],
            'reply_to_id'   => ['nullable', 'integer'],
            'msg'           => ['nullable', 'string'],
            'image'         => ['nullable', 'file', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:20480'],
            'voice'         => ['nullable', 'file', 'max:51200'],
            'images'        => ['nullable', 'array', 'max:10'],
            'images.*'      => ['file', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:20480'],
            'video'         => ['nullable', 'file', 'mimes:mp4,mov,webm,mkv', 'max:102400'],
            'document'      => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,csv,ppt,pptx,txt,odt,ods', 'max:51200'],
            'quality'       => ['nullable', 'in:standard,hd'],
            'location'      => ['nullable', 'array'],
            'location.lat'  => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.lng'  => ['required_with:location', 'numeric', 'between:-180,180'],
            'location.address' => ['nullable', 'string', 'max:500'],
            'location.is_live' => ['nullable', 'boolean'],
            'location.live_duration' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'contact'       => ['nullable', 'array'],
            'contact.name'  => ['required_with:contact', 'string', 'max:150'],
            'contact.phone' => ['required_with:contact', 'string', 'max:40'],
        ];

        if ($adminSide) {
            $rules['user_id'] = ['required', 'exists:users,id'];
        }

        return $rules;
    }

    protected function hasMessagePayload(Request $request): bool
    {
        return $request->filled('msg') || $request->hasFile('image') || $request->hasFile('voice')
            || $request->hasFile('video') || $request->hasFile('document')
            || $request->hasFile('images') || $request->filled('location.lat')
            || $request->filled('contact.name');
    }

    /*
    |--------------------------------------------------------------------------
    | User Side Endpoints
    |--------------------------------------------------------------------------
    */

    /**
     * User sends a message to admin/support.
     * Accepts: msg (text), image (file), voice (file as audio).
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function user_send_msg(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $validator = Validator::make($request->all(), $this->messagePayloadRules());

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()], 422);
        }

        if (!$this->hasMessagePayload($request)) {
            return response()->json([
                'status' => false,
                'errors' => 'يجب إرسال نص أو صورة أو ملف صوتي (You must provide msg, image, or voice file).'
            ], 400);
        }

        try {
            $chat = $this->chatService->sendMessage($request, $actor);
            $identity = UserChatFormatter::resolveActorIdentity($actor);

            return response()->json([
                'status'  => true,
                'message' => 'تم إرسال الرسالة بنجاح',
                'data'    => UserChatFormatter::formatMessage($chat, $identity['type'], $identity['id']),
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get chat conversation messages for the authenticated user.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function user_messages(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $perPage = (int) $request->input('per_page', 50);
        $aroundId = $request->filled('around_id') ? (int) $request->input('around_id') : null;
        $data = $this->chatService->getConversationMessages($actor->id, $actor, $perPage, $aroundId);

        return response()->json([
            'status' => true,
            'data'   => $data,
        ], 200);
    }

    /**
     * User marks all admin messages in their conversation as read.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function make_user_read(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $result = $this->chatService->markAllAsRead($actor->id, $actor);

        return response()->json($result, 200);
    }

    /*
    |--------------------------------------------------------------------------
    | Admin / Employee Side Endpoints
    |--------------------------------------------------------------------------
    */

    /**
     * Get list of conversations for Admin or Employee.
     * - Admin gets all users who have chats.
     * - Employee only gets users matching:
     *   (events.sub_user or events.user_id) where events.assistant_id = Auth::user()->id.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function admin_conversations(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor || !$this->isAdminOrEmployee($actor)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized. Admin or Employee access required.'], 403);
        }

        $search = $request->input('search');
        $perPage = (int) $request->input('per_page', 30);
        $conversations = $this->chatService->getAdminConversationsList($actor, $search, $perPage);

        return response()->json([
            'status' => true,
            'data'   => $conversations,
        ], 200);
    }

    /**
     * Admin or Employee sends a message to a user.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function admin_send_msg(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor || !$this->isAdminOrEmployee($actor)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized. Admin or Employee access required.'], 403);
        }

        $validator = Validator::make($request->all(), $this->messagePayloadRules(true));

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()], 422);
        }

        if (!$this->hasMessagePayload($request)) {
            return response()->json([
                'status' => false,
                'errors' => 'يجب إرسال نص أو صورة أو ملف صوتي (You must provide msg, image, or voice file).'
            ], 400);
        }

        $targetUserId = (int) $request->input('user_id');

        // Check permission if employee
        $role = $actor->role ?? ($actor->user_type ?? 'user');
        if ($role === 'employee' && !$this->chatService->employeeCanAccessUser($actor->id, $targetUserId)) {
            return response()->json([
                'status'  => false,
                'message' => 'غير مصرح لك بمراسلة هذا المستخدم حيث أنه ليس ضمن الفعاليات المسندة إليك.'
            ], 403);
        }

        try {
            $chat = $this->chatService->sendMessage($request, $actor, $targetUserId);
            $identity = UserChatFormatter::resolveActorIdentity($actor);

            return response()->json([
                'status'  => true,
                'message' => 'تم إرسال الرسالة بنجاح',
                'data'    => UserChatFormatter::formatMessage($chat, $identity['type'], $identity['id']),
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Admin or Employee gets messages for a specific conversation.
     *
     * @param Request $request
     * @param int|string $user_id
     * @return JsonResponse
     */
    public function admin_messages(Request $request, $user_id): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor || !$this->isAdminOrEmployee($actor)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized. Admin or Employee access required.'], 403);
        }

        $targetUserId = (int) $user_id;

        // Check permission if employee
        $role = $actor->role ?? ($actor->user_type ?? 'user');
        if ($role === 'employee' && !$this->chatService->employeeCanAccessUser($actor->id, $targetUserId)) {
            return response()->json([
                'status'  => false,
                'message' => 'غير مصرح لك بعرض محادثة هذا المستخدم حيث أنه ليس ضمن الفعاليات المسندة إليك.'
            ], 403);
        }

        $perPage = (int) $request->input('per_page', 50);
        $aroundId = $request->filled('around_id') ? (int) $request->input('around_id') : null;
        $data = $this->chatService->getConversationMessages($targetUserId, $actor, $perPage, $aroundId);

        return response()->json([
            'status' => true,
            'data'   => $data,
        ], 200);
    }

    /**
     * Admin or Employee marks all user messages in the conversation as read.
     *
     * @param Request $request
     * @param int|string|null $user_id
     * @return JsonResponse
     */
    public function make_admin_read(Request $request, $user_id = null): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor || !$this->isAdminOrEmployee($actor)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized. Admin or Employee access required.'], 403);
        }

        $targetUserId = (int) ($user_id ?? $request->input('user_id'));
        if (empty($targetUserId)) {
            return response()->json(['status' => false, 'message' => 'user_id is required.'], 422);
        }

        // Check permission if employee
        $role = $actor->role ?? ($actor->user_type ?? 'user');
        if ($role === 'employee' && !$this->chatService->employeeCanAccessUser($actor->id, $targetUserId)) {
            return response()->json([
                'status'  => false,
                'message' => 'غير مصرح لك بالوصول لمحادثة هذا المستخدم.'
            ], 403);
        }

        $result = $this->chatService->markAllAsRead($targetUserId, $actor);

        return response()->json($result, 200);
    }

    /*
    |--------------------------------------------------------------------------
    | Unified Flexible Action (Convenience)
    |--------------------------------------------------------------------------
    */

    /**
     * Unified get messages endpoint.
     *
     * @param Request $request
     * @param int|string|null $user_id
     * @return JsonResponse
     */
    public function getMessages(Request $request, $user_id = null): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if ($this->isAdminOrEmployee($actor)) {
            $targetUserId = $user_id ?? $request->input('user_id');
            if (empty($targetUserId)) {
                return response()->json(['status' => false, 'message' => 'user_id is required for admin/employee.'], 422);
            }
            return $this->admin_messages($request, $targetUserId);
        }

        return $this->user_messages($request);
    }

    /**
     * Unified send message endpoint for both user and admin.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function sendMessage(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if ($this->isAdminOrEmployee($actor) && $request->has('user_id')) {
            return $this->admin_send_msg($request);
        }

        return $this->user_send_msg($request);
    }

    /**
     * Unified mark all as read endpoint.
     *
     * @param Request $request
     * @param int|string|null $user_id
     * @return JsonResponse
     */
    public function make_all_read(Request $request, $user_id = null): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if ($this->isAdminOrEmployee($actor)) {
            return $this->make_admin_read($request, $user_id);
        }

        return $this->make_user_read($request);
    }

    /*
    |--------------------------------------------------------------------------
    | Voice & Video Calling (Agora.io)
    |--------------------------------------------------------------------------
    */

    /**
     * Customer-only: Start an outgoing support call.
     * Always derives user_id from authentication; ignores any client-sent user_id.
     */
    public function userStartCall(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if ($this->isAdminOrEmployee($actor) || ($actor->user_type ?? 'user') !== 'user') {
            return response()->json(['status' => false, 'message' => 'Forbidden: customer account required.'], 403);
        }

        return $this->handleStartCall($request, $actor, true);
    }

    /**
     * Customer-only: Accept/join an incoming call and get Agora RTC credentials.
     */
    public function userGetCallToken(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if ($this->isAdminOrEmployee($actor) || ($actor->user_type ?? 'user') !== 'user') {
            return response()->json(['status' => false, 'message' => 'Forbidden: customer account required.'], 403);
        }

        return $this->handleGetCallToken($request, $actor);
    }

    /**
     * Customer-only: End, reject, cancel, or mark a call as missed/busy (idempotent).
     */
    public function userEndCall(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if ($this->isAdminOrEmployee($actor) || ($actor->user_type ?? 'user') !== 'user') {
            return response()->json(['status' => false, 'message' => 'Forbidden: customer account required.'], 403);
        }

        return $this->handleEndCall($request, $actor);
    }

    /**
     * Admin / Employee / Unified: Start a Voice or Video Call session.
     */
    public function startCall(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        return $this->handleStartCall($request, $actor, !$this->isAdminOrEmployee($actor));
    }

    /**
     * Admin / Employee / Unified: Get Agora token to join/accept an ongoing call.
     */
    public function getCallToken(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        return $this->handleGetCallToken($request, $actor);
    }

    /**
     * Admin / Employee / Unified: End, reject, or cancel a call session (idempotent).
     */
    public function endCall(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        return $this->handleEndCall($request, $actor);
    }

    protected function handleStartCall(Request $request, $actor, bool $customerOnly): JsonResponse
    {
        $rules = [
            'call_type' => ['nullable', 'in:voice,video'],
        ];
        if (!$customerOnly) {
            $rules['user_id'] = ['required', 'integer', 'exists:users,id'];
        }

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $callType = $request->input('call_type', 'voice') ?: 'voice';
        $targetUserId = $customerOnly ? null : (int) $request->input('user_id');

        return $this->executeCallAction(fn () => $this->callService->startCall($actor, $callType, $targetUserId));
    }

    protected function handleGetCallToken(Request $request, $actor): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'channel_name' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        return $this->executeCallAction(fn () => $this->callService->acceptOrJoinCall($actor, $request->input('channel_name')));
    }

    protected function handleEndCall(Request $request, $actor): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'channel_name' => ['required', 'string'],
            'reason'       => ['nullable', 'in:ended,rejected,missed,busy,cancelled'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $reason = $request->input('reason', UserCall::STATUS_ENDED) ?: UserCall::STATUS_ENDED;

        return $this->executeCallAction(fn () => $this->callService->endCall($actor, $request->input('channel_name'), $reason));
    }

    protected function executeCallAction(callable $callback): JsonResponse
    {
        try {
            return response()->json([
                'status' => true,
                'data'   => $callback(),
            ], 200);
        } catch (HttpExceptionInterface $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], $e->getStatusCode());
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Authenticate private Pusher channels for API/mobile clients.
     * Always returns standard Pusher {"auth": "KEY:SIGNATURE"} payload.
     */
    public function broadcastAuth(Request $request): JsonResponse
    {
        $actor = $this->resolveActor($request);
        if (!$actor) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $validator = Validator::make($request->all(), [
            'channel_name' => ['required', 'string'],
            'socket_id'    => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $channelName = $request->input('channel_name');
        $socketId = $request->input('socket_id');

        if (!$this->canSubscribeToChannel($actor, $channelName)) {
            return response()->json([
                'status'  => false,
                'message' => 'Forbidden: you are not authorized to subscribe to this channel.',
            ], 403);
        }

        $config = config('broadcasting.connections.pusher');
        if (empty($config['key']) || empty($config['secret'])) {
            return response()->json([
                'status'  => false,
                'message' => 'Pusher credentials are not configured on the server.',
            ], 500);
        }

        try {
            $pusher = new Pusher(
                $config['key'],
                $config['secret'],
                $config['app_id'] ?? '',
                $config['options'] ?? []
            );

            $authPayload = json_decode($pusher->authorizeChannel($channelName, $socketId), true);

            return response()->json($authPayload, 200);
        } catch (PusherException $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Strict private channel authorization check.
     */
    protected function canSubscribeToChannel($actor, string $channelName): bool
    {
        $identity = UserChatFormatter::resolveActorIdentity($actor);

        if (!$identity['is_admin_side']) {
            return $channelName === ('private-user-chat.' . $identity['id']);
        }

        if ($channelName === 'private-admin-user-chat') {
            return true;
        }

        if (preg_match('/^private-user-chat\.(\d+)$/', $channelName, $matches)) {
            $targetUserId = (int) $matches[1];
            if ($identity['role'] === 'admin') {
                return true;
            }
            return $this->chatService->employeeCanAccessUser($identity['id'], $targetUserId);
        }

        return false;
    }
}
