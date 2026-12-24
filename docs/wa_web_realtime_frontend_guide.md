# دليل ربط WhatsApp Web Realtime للفرونت إند (Frontend Integration Guide)

هذا الدليل يحتوي على كل الـ **Keys والـ Values** والخطوات والأكواد الجاهزة لربط شاشة شات الواتساب (`/admin/wa_web/*`) بشكل **Realtime** عبر **Socket.IO v4** بدون أي تعطيل.

---

## 1. ملخص القيم والـ Keys المطلوبة (Ready-to-Use Config)

| الإعداد (Key) | القيمة (Value) | ملاحظات |
| :--- | :--- | :--- |
| **REST API Base URL** | `https://mazoom.online` | لطلبات `GET` / `POST` (جلب الشات، الرسائل، الإرسال) |
| **REST Auth Header** | `Authorization: Bearer <ADMIN_TOKEN>` | توكن الأدمن المسجل دخول |
| **Socket.IO URL** | `https://mazoom.online` | تم اختباره ويعمل عبر `https` و `wss` |
| **Socket.IO Path** | `/socket.io` | المسار الافتراضي |
| **Socket.IO Client Version** | `v4` (`socket.io-client@^4.8.0`) | مهم جداً استخدام إصدار v4 |
| **Transports** | `['websocket', 'polling']` | يدعم WebSocket مباشر و Polling |
| **Socket Auth / API Key** | **غير مطلوب حالياً (لا يوجد)** | الاتصال مفتوح بـ `CORS_ORIGIN=*` |
| **Join Room Event (Emit)** | `join_session` | يُرسل بعد الاتصال مباشرة مع قيمة `session_key` |
| **Join Room Payload** | `"<session_key>"` (String) | مثال: `"ahmedyahia"` |

> **مهم:** لا تحتاج أي `PUSHER_APP_KEY` أو `Laravel Echo` لهذا الجزء؛ شات `wa_web` يعمل مباشرة على **Socket.IO** الخاص بخدمة الواتساب.

---

## 2. تثبيت المكتبة في الفرونت

```bash
npm install socket.io-client
```

---

## 3. قائمة جميع الـ Events وشكل البيانات (Payloads)

بعد إرسال `socket.emit('join_session', sessionKey)`، سيستقبل الفرونت الأحداث التالية لحظياً:

### أ) `messages.upsert` — وصول أو إرسال رسالة جديدة
```json
{
  "sessionId": "ahmedyahia",
  "type": "notify",
  "messages": [
    {
      "message_id": "3EB0A1B2C3D4...",
      "jid": "179795954524314@lid",
      "from_me": false,
      "sender_phone": "201206610346",
      "chat_name": "Ahmed",
      "message_type": "text",
      "body": "السلام عليكم",
      "media_url": null,
      "status": "received",
      "timestamp": 1798065000
    }
  ]
}
```
> **ملاحظة:** `type === "notify"` يعني رسالة حية (Live). في حالة الوسائط (`image`, `video`, `audio`, `document`, `sticker`) ستجد رابط الملف في `media_url`.

---

### ب) `chats.upsert` — تحديث قائمة المحادثات (Sidebar)
يصل عند وجود رسالة جديدة أو تغيّر `unread_count` أو اسم/رقم العميل:
```json
{
  "sessionId": "ahmedyahia",
  "chats": [
    {
      "jid": "179795954524314@lid",
      "phone": "201206610346",
      "name": "Ahmed",
      "unread_count": 1,
      "last_message": "السلام عليكم",
      "last_message_at": 1798065000
    }
  ]
}
```

---

### ج) `messages.update` — تحديث حالة الرسالة (علامات الصح)
```json
{
  "sessionId": "ahmedyahia",
  "updates": [
    {
      "jid": "201206610346@s.whatsapp.net",
      "message_id": "3EB0A1B2C3D4...",
      "status": "read"
    }
  ]
}
```
قيم `status` الممكنة: `pending` | `sent` | `delivered` | `read` | `played` | `failed`.

---

### د) `connection.update` — تغيّر حالة اتصال الجلسة
```json
{
  "sessionId": "ahmedyahia",
  "state": "connected",
  "phone": "201206610346",
  "name": "Mazoom"
}
```
أو عند الفصل:
```json
{
  "sessionId": "ahmedyahia",
  "state": "disconnected",
  "reason": 401
}
```

---

### هـ) `qr` — توليد/تحديث رمز QR
```json
{
  "sessionId": "ahmedyahia",
  "state": "qr_ready",
  "qr_raw": "2@...",
  "qr_base64": "data:image/png;base64,..."
}
```

---

### و) `pairing_code` — كود الربط برقم الهاتف
```json
{
  "sessionId": "ahmedyahia",
  "state": "qr_ready",
  "phone": "201206610346",
  "pairing_code": "YR1BTD21"
}
```

---

### ز) `history.synced` — انتهاء مزامنة المحادثات القديمة
```json
{
  "sessionId": "ahmedyahia",
  "chats_count": 42
}
```
> عند استلام هذا الحدث، يُنصح بإعادة طلب `GET /admin/wa_web/sessions/{sessionKey}/chats` لتحديث القائمة كاملة.

---

### ح) `call` — مكالمة واتساب واردة
```json
{
  "sessionId": "ahmedyahia",
  "calls": [
    {
      "id": "CALL_ID",
      "from": "201206610346@s.whatsapp.net",
      "status": "offer",
      "isVideo": false
    }
  ]
}
```

---

## 4. خطوات الربط الكاملة (Flow)

1. **تحميل المحادثات عند فتح الصفحة (REST API):**
   ```http
   GET https://mazoom.online/admin/wa_web/sessions/{sessionKey}/chats
   Authorization: Bearer <ADMIN_TOKEN>
   ```
2. **فتح اتصال Socket.IO والانضمام للجلسة:**
   - الاتصال بـ `https://mazoom.online` على المسار `/socket.io`.
   - داخل `socket.on('connect', ...)` يتم عمل `socket.emit('join_session', sessionKey)` (حتى يعيد الانضمام تلقائياً لو انقطع النت ورجع).
3. **عند اختيار محادثة من القائمة (REST API):**
   ```http
   GET https://mazoom.online/admin/wa_web/sessions/{sessionKey}/chats/{encodeURIComponent(jid)}/messages?limit=50
   Authorization: Bearer <ADMIN_TOKEN>
   ```
   > **مهم جداً:** استخدم `encodeURIComponent(jid)` لأن الـ `jid` يحتوي على `@` (مثل `179795954524314%40lid`).
4. **إرسال رسالة جديدة (REST API):**
   ```http
   POST https://mazoom.online/admin/wa_web/sessions/{sessionKey}/messages/send
   Authorization: Bearer <ADMIN_TOKEN>
   Content-Type: application/json
   ```
   ```json
   {
     "to": "179795954524314@lid",
     "type": "text",
     "text": "أهلاً بك"
   }
   ```
   *(ولرفع صورة/فيديو/صوت/ملف: أرسل `multipart/form-data` مع `to`, `type`, `file`)*
5. **تحديث الواجهة لحظياً عبر Socket.IO:**
   - عند `messages.upsert`: أضف الرسالة للمحادثة المفتوحة (مع منع التكرار باستخدام `message_id`).
   - عند `chats.upsert`: حدّث المحادثة في القائمة الجانبية وأعد ترتيب القائمة تنازلياً حسب `last_message_at`.
   - عند `messages.update`: حدّث `status` للرسالة المطابقة لـ `message_id`.

---

## 5. كود جاهز للفرونت (JavaScript / React Hook)

```javascript
import { useEffect, useRef } from 'react';
import { io } from 'socket.io-client';

const WA_SOCKET_URL = 'https://mazoom.online';
const WA_SOCKET_PATH = '/socket.io';

/**
 * توحيد صيغة الوقت سواء جاي Unix timestamp (من Socket) أو ISO string (من REST API)
 */
export function normalizeTimestamp(ts) {
  if (!ts) return new Date().toISOString();
  if (typeof ts === 'number') {
    return new Date(ts < 1e12 ? ts * 1000 : ts).toISOString();
  }
  return new Date(ts).toISOString();
}

/**
 * مقارنة هل الرسالة تخص المحادثة المفتوحة حالياً
 * (مهم لأن واتساب يستخدم أحياناً @lid وأحياناً @s.whatsapp.net لنفس الرقم)
 */
export function isSameChat(activeChat, incomingMsg) {
  if (!activeChat || !incomingMsg) return false;
  if (activeChat.jid && incomingMsg.jid && activeChat.jid === incomingMsg.jid) {
    return true;
  }
  if (activeChat.phone && incomingMsg.sender_phone && activeChat.phone === incomingMsg.sender_phone) {
    return true;
  }
  return false;
}

export function useWaWebRealtime({
  sessionKey,
  activeChat,
  onNewMessages,
  onChatsUpsert,
  onMessagesStatusUpdate,
  onConnectionUpdate,
  onQrUpdate,
  onHistorySynced,
}) {
  const activeChatRef = useRef(activeChat);
  activeChatRef.current = activeChat;

  useEffect(() => {
    if (!sessionKey) return;

    const socket = io(WA_SOCKET_URL, {
      path: WA_SOCKET_PATH,
      transports: ['websocket', 'polling'],
      reconnection: true,
      reconnectionAttempts: Infinity,
      reconnectionDelay: 2000,
    });

    const joinRoom = () => {
      socket.emit('join_session', sessionKey);
    };

    socket.on('connect', joinRoom);

    // 1. رسائل جديدة
    socket.on('messages.upsert', (payload) => {
      if (payload?.sessionId !== sessionKey) return;
      const incoming = (payload.messages || []).map((m) => ({
        ...m,
        message_timestamp: normalizeTimestamp(m.timestamp || m.message_timestamp),
      }));

      const forActiveChat = incoming.filter((m) => isSameChat(activeChatRef.current, m));
      if (forActiveChat.length > 0 && onNewMessages) {
        onNewMessages(forActiveChat);
      }
    });

    // 2. تحديث قائمة الشات
    socket.on('chats.upsert', (payload) => {
      if (payload?.sessionId !== sessionKey) return;
      const normalizedChats = (payload.chats || []).map((c) => ({
        ...c,
        last_message_at: c.last_message_at ? normalizeTimestamp(c.last_message_at) : null,
      }));
      if (normalizedChats.length > 0 && onChatsUpsert) {
        onChatsUpsert(normalizedChats);
      }
    });

    // 3. تحديث حالة الرسائل (sent / delivered / read)
    socket.on('messages.update', (payload) => {
      if (payload?.sessionId !== sessionKey) return;
      if (Array.isArray(payload.updates) && onMessagesStatusUpdate) {
        onMessagesStatusUpdate(payload.updates);
      }
    });

    // 4. حالة الاتصال
    socket.on('connection.update', (payload) => {
      if (payload?.sessionId !== sessionKey) return;
      onConnectionUpdate?.(payload);
    });

    // 5. QR
    socket.on('qr', (payload) => {
      if (payload?.sessionId !== sessionKey) return;
      onQrUpdate?.(payload);
    });

    // 6. اكتمال المزامنة
    socket.on('history.synced', (payload) => {
      if (payload?.sessionId !== sessionKey) return;
      onHistorySynced?.(payload);
    });

    return () => {
      socket.disconnect();
    };
  }, [sessionKey]);
}
```

### مثال تحديث الـ State بدون تكرار الرسائل (Deduplication):
```javascript
// داخل onNewMessages:
setMessages((prev) => {
  const existingIds = new Set(prev.map((m) => m.message_id));
  const uniqueNew = newMsgs.filter((m) => !existingIds.has(m.message_id));
  return [...prev, ...uniqueNew];
});

// داخل onChatsUpsert:
setChats((prev) => {
  const map = new Map(prev.map((c) => [c.jid, c]));
  for (const chat of updatedChats) {
    const old = map.get(chat.jid) || {};
    map.set(chat.jid, { ...old, ...chat });
  }
  return Array.from(map.values()).sort(
    (a, b) => new Date(b.last_message_at || 0) - new Date(a.last_message_at || 0)
  );
});

// داخل onMessagesStatusUpdate:
setMessages((prev) =>
  prev.map((m) => {
    const upd = updates.find((u) => u.message_id === m.message_id);
    return upd ? { ...m, status: upd.status } : m;
  })
);
```

---

## 6. نقاط مهمة حتى لا يتعطل الفرونت (Important Gotchas)

1. **ترميز `jid` في الرابط:** دائماً مرر `encodeURIComponent(jid)` في رابط جلب الرسائل لأن `@` تتحول إلى `%40` (مثال: `179795954524314%40lid`).
2. **صيغة الوقت مختلفة بين REST و Socket:**
   - في **REST API**: `message_timestamp` و `last_message_at` بصيغة ISO String (`"2026-12-24T00:09:48.000000Z"`).
   - في **Socket.IO**: `timestamp` و `last_message_at` بصيغة Unix seconds (`1798065000`).
   - دالة `normalizeTimestamp()` في الكود أعلاه توحّد الاثنين تلقائياً.
3. **منع تكرار الرسائل:** عند الإرسال عبر `POST /messages/send`، قد تضيف الرسالة للواجهة من response الـ API ثم تصل مرة أخرى عبر `messages.upsert` — لذلك دائماً فلتر بـ `message_id`.
4. **إعادة الانضمام بعد انقطاع النت:** ضع `socket.emit('join_session', sessionKey)` داخل `socket.on('connect', ...)` وليس خارجها.
5. **محادثات `@lid` و `@s.whatsapp.net`:** قد تكون المحادثة مفتوحة بـ `@lid` وتصل رسالة برقم الهاتف (`sender_phone`)، لذلك استخدم دالة `isSameChat()` لمطابقة `jid` أو `phone`.

---

## 7. اختبار سريع عبر Postman (Socket.IO)

1. افتح **New** ← **Socket.IO**.
2. **URL:** `https://mazoom.online`
3. من **Settings**: اختر **Client version = v4** و **Handshake Path = `/socket.io`**.
4. من **Events**: أضف وفعّل `messages.upsert` و `chats.upsert` و `messages.update` و `connection.update`.
5. اضغط **Connect**.
6. من **Message**:
   - **Event Name:** `join_session`
   - **Type:** `Text`
   - **Body:** `ahmedyahia`
   - اضغط **Send**.
7. أرسل رسالة واتساب للرقم المربوط أو عبر `POST https://mazoom.online/admin/wa_web/sessions/ahmedyahia/messages/send` وستظهر لك الأحداث فوراً.

*(لتفاصيل باقي REST APIs راجع ملف [wa_web_api.md](./wa_web_api.md))*
