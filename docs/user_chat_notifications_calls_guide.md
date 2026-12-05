# User Frontend Guide: Chat, Firebase Notifications & Voice/Video Calls

This guide explains everything the **User (Mobile / Web) Frontend** needs to enable **Firebase Cloud Messaging (FCM)** notifications, handle **regular notifications**, and run **Agora Voice & Video Calls** with **Pusher + Firebase** in the Mazoum chat system.

---

## 1. Firebase Cloud Messaging (FCM) Setup

### 1.1 Registering the Device Token (`fcm_token`)
The backend stores the user's FCM token in `users.device_token`. Send `fcm_token` when the user registers or logs in:

- **Register / Login:** Include `fcm_token` in the request body to `AuthController` (e.g. `register` / `login`).
- **Token Refresh:** Whenever Firebase refreshes the client token (`onTokenRefresh`), send the updated `fcm_token` to the backend so `users.device_token` stays up to date.

### 1.2 Receiving Regular Notifications
Whenever the backend creates a database notification (`Notifications::create(...)`), `NotificationsObserver` automatically sends an FCM push notification to `users.device_token`.

**FCM Payload Structure (Regular Notification):**
```json
{
  "notification": {
    "title": "<ar_title>",
    "body": "<ar_description>"
  },
  "data": {
    "notification_id": "123",
    "type": "event_invitation",
    "item_id": "45",
    "url": "https://...",
    "deep_link": "mazoom://event/45"
  }
}
```
> **Note:** In FCM HTTP v1, all values inside `data` are always **strings** (and optional fields that are `null` on the server are omitted).

### 1.3 Supported `deep_link` Convention (Complete List)
Every FCM notification includes `data.deep_link` using the `mazoom://` scheme:

| Notification `type` | `deep_link` Format | Example | Target Screen |
| :--- | :--- | :--- | :--- |
| `support_call` (call push) | `mazoom://support-call/{channel_name}` | `mazoom://support-call/call_15_abc123` | Incoming Support Call screen |
| `event`, `event_invitation`, `accept_event`, `refuse_event` | `mazoom://event/{item_id}` (or `mazoom://event` if no `item_id`) | `mazoom://event/45` | Event details / RSVP screen |
| `event-msg` | `mazoom://event-messages/{item_id}` (or `mazoom://event-messages` if no `item_id`) | `mazoom://event-messages/45` | Event congratulations / apology messages screen |
| `custom_event`, `custom-event` | `mazoom://custom-event/{item_id}` (or `mazoom://custom-event` if no `item_id`) | `mazoom://custom-event/12` | Custom event details screen |
| `chat`, `user_chat`, `support_chat` | `mazoom://support-chat` | `mazoom://support-chat` | Support chat screen |
| Any other `type` | `mazoom://{type-with-hyphens}/{item_id}` (or `mazoom://{type-with-hyphens}`) | `mazoom://order-update/9` | Matching feature screen |
| Empty / missing `type` | `mazoom://notifications/{notification_id}` (or `mazoom://notifications`) | `mazoom://notifications/123` | Notifications list / detail |

**How the User App Should Handle Regular Notifications:**
1. **App in Foreground:**
   - Listen to `onMessage` (Firebase foreground listener).
   - Check if `data.key === "you_have_call"` or `notification.title` starts with `"you_have_call"` (see Section 2).
   - If it is **not** a call notification, display an in-app banner / local notification using `notification.title` and `notification.body`, and optionally refresh the notifications list.
2. **App in Background / Terminated (Tapped by User):**
   - Listen to `onMessageOpenedApp` and `getInitialMessage()`.
   - Read `data.deep_link` first to route directly to the target screen (with `data.type`, `data.item_id`, `data.notification_id`, and `data.url` available as extra context).

---

## 2. Voice & Video Calls (Agora + Pusher + Firebase)

Calls use **three** coordinated layers:
1. **REST API** (`UserChatController`) to start, accept/join, and end calls and get Agora RTC tokens.
2. **Pusher (`user_call_event`)** for real-time signaling while the app is open (`incoming`, `accepted`, `rejected`, `ended`, `missed`, `busy`, `cancelled`).
3. **Firebase (`you_have_call`)** to wake up the user's device and show the incoming call screen even when the app is in the background or closed.

---

### 2.1 Detecting an Incoming Call & When to Open the Call Screen

When an Admin or Employee calls a User, the backend:
1. Broadcasts `user_call_event` (`action: "incoming"`) on Pusher channel `private-user-chat.{user_id}`.
2. Sends an **FCM push notification** to `users.device_token` with `you_have_call` at the start of `title` and `body`, plus `data.key = "you_have_call"`.

**FCM Payload for Incoming Call:**
```json
{
  "notification": {
    "title": "you_have_call مكالمة صوتية واردة",
    "body": "you_have_call لديك مكالمة صوتية واردة من الدعم الفني"
  },
  "data": {
    "key": "you_have_call",
    "channel_name": "call_15_abc123",
    "call_type": "voice",
    "caller_name": "الدعم الفني",
    "deep_link": "mazoom://support-call/call_15_abc123"
  }
}
```
*(For video calls, `call_type` is `"video"` and the Arabic label is `"مكالمة فيديو"`.)*

**Exact Rules for Opening the Incoming Call Screen:**
Open the **Incoming Call Screen** immediately when **either** of these arrives (and deduplicate by `channel_name` so you don't open it twice):
1. **Via Firebase (Foreground, Background, or Terminated):**
   - `data.key === "you_have_call"` **OR**
   - `notification.title` starts with `"you_have_call"` **OR** `notification.body` starts with `"you_have_call"`.
   - **Display tip:** Strip the `"you_have_call "` prefix before rendering the title/body in your custom UI or CallKit/ConnectionService screen.
   - Extract `channel_name`, `call_type` (`"voice"` | `"video"`), and `caller_name` from `data`.
2. **Via Pusher (`user_call_event` with `action === "incoming"`):**
   - Extract `channel_name`, `call_type`, and `caller_name` from the event payload.

> **Important:** Do **NOT** join the Agora channel yet when the incoming call screen opens. First let the user tap **Accept** (or **Reject**).

---

### 2.2 User Call API Endpoints

All routes below are under `/api/user_chat` (authenticated user):

#### 1) Start an Outgoing Call (User → Support)
- **Endpoint:** `POST /api/user_chat/call/start`
- **Body:**
```json
{
  "call_type": "voice"
}
```
  - `call_type`: `"voice"` (default) or `"video"`.
- **Success Response (`200`):**
```json
{
  "status": true,
  "data": {
    "app_id": "e265024e9aa7486299b48099eb9c0962",
    "channel_name": "call_15_...",
    "token": "<agora_rtc_token>",
    "uid": 15
  }
}
```
- **Error `409`:** User already has an active ringing/accepted call.
- **Next step:** Open the **Outgoing Call (Ringing) Screen** and join the Agora RTC channel using `app_id`, `channel_name`, `token`, and `uid`. Wait for `user_call_event` (`action: "accepted"`) or a terminal action (`rejected`, `ended`, `missed`, `busy`, `cancelled`).

#### 2) Accept / Join an Incoming Call
Call this **only when the user taps Accept** on the Incoming Call Screen:
- **Endpoint:** `POST /api/user_chat/call/token`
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
    "uid": 15
  }
}
```
- **Error `404`:** Call expired or already ended. Close the call screen and show a "Call ended / missed" message.
- **Next step:** Initialize Agora RTC Engine with `app_id`, enable audio (and video if `call_type === "video"`), and call `joinChannel(token, channel_name, uid)`. Switch UI from **Ringing** to **In-Call**.

#### 3) End / Reject / Cancel a Call (Idempotent)
- **Endpoint:** `POST /api/user_chat/call/end`
- **Body:**
```json
{
  "channel_name": "call_15_...",
  "reason": "ended"
}
```
  - `reason` (optional, default `"ended"`): `"ended"` | `"rejected"` | `"missed"` | `"busy"` | `"cancelled"`.
    - Tap **Reject** on incoming call → send `"rejected"`.
    - Tap **Cancel** while outgoing call is ringing → send `"cancelled"`.
    - Tap **Hang Up** during active call → send `"ended"`.
    - Already on another call → send `"busy"`.
- **Next step:** Leave the Agora channel (`leaveChannel()`), destroy/release local video/audio tracks, and close the Call Screen.

---

### 2.3 Pusher Real-Time Setup (User Side)

#### Channel Authentication
- **Endpoint:** `POST /api/broadcasting/auth`
- **Body:**
```json
{
  "channel_name": "private-user-chat.{user_id}",
  "socket_id": "<pusher_socket_id>"
}
```
- **Subscribe to:** `private-user-chat.{user_id}`
- **Listen for Call Event:** `user_call_event`

**`user_call_event` Payloads:**
- `incoming`: `{ "action": "incoming", "user_id": 15, "channel_name": "...", "call_type": "voice", "caller_name": "الدعم الفني" }`
- `accepted`: `{ "action": "accepted", "user_id": 15, "channel_name": "...", "call_type": "voice" }` → Stop ringback tone, show active call timer.
- `rejected` | `ended` | `missed` | `busy` | `cancelled`:
  `{ "action": "<status>", "user_id": 15, "channel_name": "..." }` → If `channel_name` matches your current call, immediately leave Agora channel, stop ringing, and close the Call Screen.

> **Ring Timeout:** The server enforces a **60-second** ring timeout (`RING_TIMEOUT_SECONDS = 60`). If no one answers within 60 seconds, the call transitions to `missed`.

---

## 3. User Chat Endpoints Summary

All under `/api/user_chat` (authenticated user):

| Action | Method & URL | Key Parameters |
| :--- | :--- | :--- |
| Get messages | `GET /api/user_chat/messages` | — |
| Send message | `POST /api/user_chat/send_message` | `msg`, `image`, `images[]`, `voice`, `video`, `document`, `location`, `contact`, `reply_to_id`, `client_msg_id` |
| Mark all read | `POST /api/user_chat/read_all` | — |
| Typing indicator | `POST /api/user_chat/typing` | — |
| Mark delivered | `POST /api/user_chat/delivered` | — |
| React / Edit / Delete / Pin / Favorite | `POST/PUT/DELETE /api/user_chat/messages/{id}/...` | See `UserChatActionController` routes |
