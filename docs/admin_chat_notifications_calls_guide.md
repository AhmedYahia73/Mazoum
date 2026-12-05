# Admin / Employee Frontend Guide: Chat, Notifications & Voice/Video Calls

This guide explains everything the **Admin / Employee Frontend (Web Dashboard or Mobile App)** needs to manage **chat**, **Firebase call notifications**, **Pusher real-time call events**, and **Agora Voice & Video Calls** in Mazoum.

---

## 1. Authentication & Roles

Both **Admins** and **Employees** use the same underlying `UserChatController` and `UserCallService`:
- **API routes:** `/api/admin/user_chat/...` (or `/api/user_chat/...` for unified token-based clients)
- **Web Admin routes (`routes/admin.php`):** `/admin/user_chat/...`
- **Employee Authorization:** Employees can only chat with or call users assigned to their events. If unauthorized, the server returns `403`.

---

## 2. Voice & Video Calls (Agora + Pusher + Firebase)

When an Admin or Employee starts a call to a customer (`user_id`), the backend automatically:
1. Creates a `UserCall` record with status `ringing` and a **60-second** ring timeout (`RING_TIMEOUT_SECONDS = 60`).
2. Issues an Agora RTC token for the Admin/Employee (`uid = 100000000 + admin_id` for admins, `200000000 + employee_id` for employees).
3. Broadcasts `user_call_event` (`action: "incoming"`) on Pusher (`private-user-chat.{user_id}` and `admin-user-chat`).
4. **Sends a Firebase (FCM) push notification** to the target user's `users.device_token` with `you_have_call` at the start of `title` and `body` (and `data.key = "you_have_call"`), so the user's device wakes up and opens the Incoming Call Screen.

> **Note on Firebase Notifications for Admin:**
> - **Outgoing calls (Admin → User):** You do **not** need to send any Firebase notification from the frontend — the backend's `UserCallService` sends it automatically when `POST .../call/start` is called.
> - **Incoming calls (User → Admin):** Customers do not target a specific admin's `device_token`; instead, the Admin/Employee dashboard receives incoming calls in real time via **Pusher** on `admin-user-chat` (or `private-admin-user-chat`).

---

### 2.1 Admin Call API Endpoints

#### 1) Start an Outgoing Call (Admin/Employee → User)
- **Endpoint:**
  - API: `POST /api/admin/user_chat/call/start` (or `POST /api/user_chat/call/start`)
  - Web Admin: `POST /admin/user_chat/call/start`
- **Body:**
```json
{
  "user_id": 15,
  "call_type": "voice"
}
```
  - `user_id` (**required**): Target customer's `users.id`.
  - `call_type` (optional, default `"voice"`): `"voice"` or `"video"`.
- **Success Response (`200`):**
```json
{
  "status": true,
  "data": {
    "app_id": "e265024e9aa7486299b48099eb9c0962",
    "channel_name": "call_15_...",
    "token": "<agora_rtc_token>",
    "uid": 100000001
  }
}
```
- **Error `409`:** The target user is currently busy in another active call.
- **Error `403`:** Employee is not assigned to any event belonging to this user.
- **What the Admin Frontend Should Do:**
  1. Open the **Outgoing Call Screen** showing "Ringing..." (`جاري الاتصال...`).
  2. Initialize Agora RTC with `app_id` and call `joinChannel(token, channel_name, uid)`.
  3. Start a local ringback sound and wait for `user_call_event` on Pusher:
     - `accepted` → Stop ringback sound, start call timer, enable audio/video streams.
     - `rejected` / `busy` / `missed` / `ended` → Leave Agora channel, show status message, close Call Screen.
  4. If the Admin cancels before the user answers, call `/call/end` with `reason: "cancelled"`.

#### 2) Accept / Join an Incoming Call (User → Admin/Employee)
When a customer starts a call, the Admin/Employee receives `user_call_event` (`action: "incoming"`) via Pusher.
- **When to Open the Incoming Call Screen:**
  - Immediately when `user_call_event` arrives with `action === "incoming"` (deduplicate by `channel_name`).
  - Display `caller_name`, `user_id`, and `call_type` (`voice` | `video`) with **Accept** and **Reject** buttons.
- **When Admin Taps Accept:**
  - **Endpoint:**
    - API: `POST /api/admin/user_chat/call/token` (or `POST /api/user_chat/call/token`)
    - Web Admin: `POST /admin/user_chat/call/token`
  - **Body:**
```json
{
  "channel_name": "call_15_..."
}
```
  - **Success Response (`200`):**
```json
{
  "status": true,
  "data": {
    "app_id": "<agora_app_id>",
    "channel_name": "call_15_...",
    "token": "<agora_rtc_token>",
    "uid": 100000001
  }
}
```
  - **Error `404`:** Call expired or already ended/cancelled. Close the Incoming Call Screen.
  - **Next step:** Join Agora RTC using `app_id`, `channel_name`, `token`, and `uid`.

#### 3) End / Reject / Cancel a Call
- **Endpoint:**
  - API: `POST /api/admin/user_chat/call/end` (or `POST /api/user_chat/call/end`)
  - Web Admin: `POST /admin/user_chat/call/end`
- **Body:**
```json
{
  "channel_name": "call_15_...",
  "reason": "ended"
}
```
  - `reason`: `"ended"` (hang up active call) | `"rejected"` (decline incoming call) | `"cancelled"` (cancel outgoing call before answer) | `"missed"` | `"busy"`.
- **Next step:** Leave Agora channel (`leaveChannel()`), release media tracks, and close the Call Screen.

---

### 2.2 Pusher Real-Time Setup (Admin / Employee Side)

#### Channel Subscription
- **Public/Support Channel:** `admin-user-chat`
- **Private Channels (via `POST /api/broadcasting/auth`):**
  - `private-admin-user-chat`
  - `private-user-chat.{user_id}` (for a specific conversation; employees are checked for event access).
- **Event Name:** `user_call_event`

**`user_call_event` Actions to Handle:**
| `action` | Payload Fields | Admin UI Action |
| :--- | :--- | :--- |
| `incoming` | `user_id`, `channel_name`, `call_type`, `caller_name` | Open Incoming Call Modal/Screen (if not initiated by this admin) |
| `accepted` | `user_id`, `channel_name`, `call_type` | Stop ringback, start active call timer (if another admin answered, dismiss incoming modal) |
| `rejected` | `user_id`, `channel_name` | Leave Agora channel, show "Call rejected", close Call Screen |
| `ended` | `user_id`, `channel_name` | Leave Agora channel, close Call Screen |
| `cancelled` | `user_id`, `channel_name` | Dismiss Incoming Call Modal, leave Agora channel |
| `missed` | `user_id`, `channel_name` | Leave Agora channel, show "No answer", close Call Screen |
| `busy` | `user_id`, `channel_name` | Leave Agora channel, show "User busy", close Call Screen |

---

## 3. Firebase Notifications Reference (What the User App Receives)

For completeness, when the Admin triggers actions on the backend:
1. **Calling a User (`startCall`):** Backend automatically sends an FCM push to `users.device_token` with:
   - `title`: `"you_have_call مكالمة صوتية واردة"` (or `"you_have_call مكالمة فيديو واردة"`)
   - `body`: `"you_have_call لديك مكالمة صوتية واردة من {callerName}"`
   - `data`: `{ "key": "you_have_call", "channel_name": "...", "call_type": "...", "caller_name": "...", "deep_link": "mazoom://support-call/{channel_name}" }`
2. **Creating a Database Notification (`Notifications::create(...)`):** `NotificationsObserver` automatically sends an FCM push to `users.device_token` with:
   - `title`: `Notifications.ar_title`
   - `body`: `Notifications.ar_description`
   - `data`: `{ "notification_id": "...", "type": "...", "item_id": "...", "url": "...", "deep_link": "mazoom://..." }`

---

## 4. Admin Chat Endpoints Summary

| Action | API Endpoint | Web Admin Endpoint | Key Parameters |
| :--- | :--- | :--- | :--- |
| List conversations | `GET /api/admin/user_chat/conversations` | `GET /admin/user_chat/conversations` | — |
| Get user messages | `GET /api/admin/user_chat/messages/{user_id}` | `GET /admin/user_chat/messages/{user_id}` | — |
| Send message | `POST /api/admin/user_chat/send_message` | `POST /admin/user_chat/send_message` | `user_id` (required), `msg`, `image`, `images[]`, `voice`, `video`, `document`, `location`, `contact`, `reply_to_id`, `client_msg_id` |
| Mark all read | `POST /api/admin/user_chat/read_all/{user_id?}` | `POST /admin/user_chat/read_all/{user_id?}` | — |
| Start call | `POST /api/admin/user_chat/call/start` | `POST /admin/user_chat/call/start` | `user_id` (required), `call_type` |
| Accept/join call | `POST /api/admin/user_chat/call/token` | `POST /admin/user_chat/call/token` | `channel_name` |
| End/reject call | `POST /api/admin/user_chat/call/end` | `POST /admin/user_chat/call/end` | `channel_name`, `reason` |
