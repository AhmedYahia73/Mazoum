# Mobile Frontend Update: FCM `deep_link` Field & Supported Routes

All Firebase Cloud Messaging (FCM) payloads sent by the Mazoum backend now include a `deep_link` field inside `data` using the unified `mazoom://` scheme so the mobile app can route users directly to the related screen when tapping a notification.

---

## 1. Updated FCM Payload Formats

### 1.1 Regular Notification
```json
{
  "notification": {
    "title": "لديك دعوة جديدة",
    "body": "تمت دعوتك إلى مناسبة جديدة"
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
> **Note:** In FCM HTTP v1, all values inside `data` are strings, and optional fields that are `null` on the server (such as `url` or `item_id` when unused) are omitted.

### 1.2 Incoming Support Call Notification (Data-Only, High Priority)
Support call pushes omit the `notification` object so Android always invokes `onMessageReceived()` to display a full-screen incoming-call UI with Answer/Decline buttons and ringtone:

```json
{
  "message": {
    "token": "<current_user_fcm_token>",
    "data": {
      "key": "you_have_call",
      "channel_name": "call_15_abc123",
      "call_type": "voice",
      "caller_name": "الدعم الفني",
      "deep_link": "mazoom://support-call/call_15_abc123"
    },
    "android": {
      "priority": "high",
      "ttl": "60s"
    }
  }
}
```
*(For video calls, `call_type` is `"video"`.)*

---

## 2. Complete List of Supported `deep_link` Routes

| Notification `type` | `deep_link` Format | Example | Target Screen |
| :--- | :--- | :--- | :--- |
| `support_call` (call push) | `mazoom://support-call/{channel_name}` | `mazoom://support-call/call_15_abc123` | Incoming Support Call screen |
| `event`, `event_invitation`, `accept_event`, `refuse_event` | `mazoom://event/{item_id}` (or `mazoom://event` if no `item_id`) | `mazoom://event/45` | Event details / RSVP screen |
| `event-msg` | `mazoom://event-messages/{item_id}` (or `mazoom://event-messages` if no `item_id`) | `mazoom://event-messages/45` | Event congratulations / apology messages screen |
| `custom_event`, `custom-event` | `mazoom://custom-event/{item_id}` (or `mazoom://custom-event` if no `item_id`) | `mazoom://custom-event/12` | Custom event details screen |
| `chat`, `user_chat`, `support_chat` | `mazoom://support-chat` | `mazoom://support-chat` | Support chat screen |
| Any other `type` | `mazoom://{type-with-hyphens}/{item_id}` (or `mazoom://{type-with-hyphens}`) | `mazoom://order-update/9` | Matching feature screen |
| Empty / missing `type` | `mazoom://notifications/{notification_id}` (or `mazoom://notifications`) | `mazoom://notifications/123` | Notifications list / detail |

---

## 3. Recommended Mobile Handling

1. **Incoming Call Detection (Foreground / Background / Terminated):**
   - Check `data.key === "you_have_call"`.
   - Display your full-screen incoming-call alert (Answer/Decline + ringtone) using `data.channel_name`, `data.call_type`, `data.caller_name` (or parse `data.deep_link`).
   - Deduplicate by `channel_name` if the Pusher event `user_call_event` (`action: "incoming"`) also arrives.
2. **Notification Tap Navigation (Background / Terminated):**
   - Read `data.deep_link` from `onMessageOpenedApp` and `getInitialMessage()` and route directly to the matching screen.
   - `data.type`, `data.item_id`, `data.notification_id`, and `data.url` remain available in `data` as fallback/extra context.
