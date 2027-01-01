# توثيق إصلاحات الميديا (`media_url`) والـ Realtime في WhatsApp Web (`wa_web`)

## ملخص المشاكل التي تم حلها

1. **`media_url` كان يرجع `null` للصور والفيديو والملصقات:**
   - في `sessionManager.js` كان تحميل الميديا يتم فقط لو `type === 'notify'`؛ وبالتالي الرسائل المرسلة من الموبايل أو الأجهزة المرتبطة (`type === 'append'`) كانت تُحفظ بدون تحميل الميديا (`media_url: null`).
   - عند وصول echo/upsert لاحق لنفس `message_id` بدون `media_url`، كان `WaWebService::persistMessage()` يكتب `null` فوق الرابط الصحيح المحفوظ مسبقاً في قاعدة البيانات (وكذلك في ذاكرة Node).
2. **الرسائل الصادرة من الداشبورد وتحديثات الشات (`append`) لم تكن تُبث Realtime:**
   - `sendMessage()` كان يحفظ الرسالة ويرجعها في الـ HTTP response فقط دون عمل `emitEvent('messages.upsert')` أو `emitEvent('chats.upsert')`.
   - `messages.upsert` لم يكن يرسل `chats.upsert` لحالات `type === 'append'`.

---

## الإعدادات العامة (REST & Socket.IO)

- **REST Base URL:** `https://mazoom.online`
- **REST Headers:**
  ```http
  Authorization: Bearer <ADMIN_TOKEN>
  Accept: application/json
  ```
- **Socket.IO URL:** `https://mazoom.online` (Path: `/socket.io`, إصدار **Socket.IO v4**)
- **Transports:** `['websocket', 'polling']`
- **Join Room Event:** `socket.emit('join_session', '<session_key>')`

---

## 1. جلب رسائل محادثة (مع `media_url`)

- **Endpoint:** `GET /admin/wa_web/sessions/{sessionKey}/chats/{jid}/messages`
- **URL Params:**
  - `sessionKey` (`string`, مطلوب): معرّف الجلسة (مثل `sed`).
  - `jid` (`string`, مطلوب): معرّف المحادثة بعد عمل URL encode (مثل `201206610346%40s.whatsapp.net`).
- **Query Params:**
  - `limit` (`integer`, اختياري، الافتراضي `50`): عدد الرسائل.
- **Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "jid": "201206610346@s.whatsapp.net",
  "data": [
    {
      "id": 1201,
      "wa_web_session_id": 12,
      "wa_web_chat_id": 3443,
      "message_id": "3EB0EF5FDFF84279771332",
      "jid": "201206610346@s.whatsapp.net",
      "from_me": true,
      "sender_phone": "201206610346",
      "message_type": "image",
      "body": "[image]",
      "media_url": "https://mazoom.online/uploads/wa_web/wa_3EB0EF5FDFF84279771332.jpg",
      "status": "sent",
      "message_timestamp": "2027-01-01T13:38:36.000000Z"
    }
  ]
}
```

### عرض الوسائط حسب `message_type`
- `image` ← `<img src={msg.media_url} />`
- `sticker` ← `<img src={msg.media_url} />` *(عادة `.webp`)*
- `video` ← `<video src={msg.media_url} controls />`
- `audio` ← `<audio src={msg.media_url} controls />`
- `document` ← رابط تحميل `<a href={msg.media_url} target="_blank">{msg.body}</a>`

---

## 2. إرسال رسالة نصية أو ميديا (ويتم بثها Realtime فوراً)

- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/messages/send`
- **Body (`multipart/form-data` عند رفع ملف، أو `JSON` مع `media_url`):**

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `to` | `string` | نعم | رقم الهاتف أو الـ `jid` الكامل |
| `type` | `string` | لا (افتراضي `text`) | `text` / `image` / `video` / `audio` / `document` |
| `text` | `string` | مطلوب مع `text` | نص الرسالة |
| `file` | `file` | مع الميديا (بديل `media_url`) | الملف المرفوع (بحد أقصى 25MB) |
| `media_url` | `url` | مع الميديا (بديل `file`) | رابط مباشر للملف |
| `caption` | `string` | لا | وصف مع الصورة/الفيديو/الملف |
| `file_name` | `string` | لا | اسم الملف عند `document` |
| `ptt` | `boolean` | لا (افتراضي `true`) | `true` = ريكورد صوتي مع `audio` |

- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "message_id": "3EB0...",
    "jid": "201206610346@s.whatsapp.net",
    "from_me": true,
    "sender_phone": "201206610346",
    "message_type": "image",
    "body": "[image]",
    "media_url": "https://mazoom.online/uploads/wa_web/wa_67754abc.jpg",
    "status": "sent",
    "timestamp": 1798810716
  }
}
```

---

## 3. الـ Realtime (Socket.IO Events & Listeners)

### شرح آلية العمل
1. يتصل الفرونت بـ `https://mazoom.online` عبر `socket.io-client` (v4).
2. فور الاتصال (`connect`) يرسل `join_session` مع `session_key` الخاص بالجلسة المفتوحة.
3. أي رسالة جديدة (واردة من العميل، أو صادرة من الموبايل `append`، أو صادرة من الداشبورد `sendMessage`) يتم بثها فوراً عبر حدث `messages.upsert` مع `media_url` جاهز للعرض.
4. أي تغيير في قائمة المحادثات (`last_message`, `unread_count`, `name`, `phone`) يُبث عبر `chats.upsert`.
5. أي تغيير في حالة الرسالة (`pending` / `sent` / `delivered` / `read` / `failed`) يُبث عبر `messages.update`.

### جدول الـ Events والـ Payloads

| Event Name | الاتجاه | الوصف |
| :--- | :--- | :--- |
| `join_session` | Emit (Frontend → Server) | الانضمام لغرفة الجلسة. Payload: `"<session_key>"` |
| `messages.upsert` | Listen (Server → Frontend) | وصول أو إرسال رسالة جديدة (بما فيها `media_url`) |
| `chats.upsert` | Listen (Server → Frontend) | تحديث قائمة المحادثات الجانبية |
| `messages.update` | Listen (Server → Frontend) | تحديث علامات الصح (`status`) |
| `connection.update` | Listen (Server → Frontend) | تغيّر حالة الجلسة (`connecting` / `qr_ready` / `connected` / `disconnected`) |

### كود Listener جاهز للفرونت إند (JavaScript / TypeScript)

```js
import { io } from 'socket.io-client';

const socket = io('https://mazoom.online', {
  path: '/socket.io',
  transports: ['websocket', 'polling'],
});

const sessionKey = 'sed'; // استبدله بـ session_key الفعلي

socket.on('connect', () => {
  console.log('WA Web Socket connected:', socket.id);
  socket.emit('join_session', sessionKey);
});

// 1) رسالة جديدة (واردة أو صادرة من الموبايل أو من الداشبورد)
socket.on('messages.upsert', ({ sessionId, type, messages }) => {
  if (sessionId !== sessionKey) return;
  messages.forEach((msg) => {
    // msg.message_type: 'text' | 'image' | 'video' | 'sticker' | 'audio' | 'document'
    // msg.media_url: رابط الملف جاهز للعرض (إن وجد)
    // اعمل upsert باستخدام msg.message_id لمنع التكرار
    upsertMessageInUI(msg);
  });
});

// 2) تحديث قائمة الشاتات (آخر رسالة + unread_count)
socket.on('chats.upsert', ({ sessionId, chats }) => {
  if (sessionId !== sessionKey) return;
  chats.forEach((chat) => {
    upsertChatInSidebar(chat);
  });
});

// 3) تحديث حالة الرسالة (pending -> sent -> delivered -> read)
socket.on('messages.update', ({ sessionId, updates }) => {
  if (sessionId !== sessionKey) return;
  updates.forEach(({ message_id, status }) => {
    updateMessageStatusInUI(message_id, status);
  });
});

// 4) حالة اتصال الجلسة
socket.on('connection.update', ({ sessionId, state, phone, name }) => {
  if (sessionId !== sessionKey) return;
  updateSessionStateInUI({ state, phone, name });
});
```

---

## ملاحظة تشغيل على السيرفر بعد رفع التعديل

بعد رفع التعديلات على السيرفر، اعمل Restart لخدمة Node.js بحساب `mazoom`:

```bash
pm2 restart wa-web-service
pm2 save
```

> الرسائل القديمة اللي اتحفظت قبل التعديل بقيمة `media_url: null` مش هتتملأ بأثر رجعي؛ الإصلاح يطبّق على كل الرسائل الجديدة (الواردة والصادرة من الموبايل أو الداشبورد).

## الملفات المعدّلة

1. [sessionManager.js](file:///c:/My%20Projects/Mazoum/whatsapp-web-service/src/sessionManager.js) — تحميل الميديا لـ `notify` و `append`، الحفاظ على `media_url` الموجود، وبث `messages.upsert` و `chats.upsert` من `sendMessage()` و `messages.upsert`.
2. [WaWebService.php](file:///c:/My%20Projects/Mazoum/app/Services/WhatsApp/WaWebService.php#L481-L505) — منع استبدال `media_url` الصحيح بقيمة `null` عند تحديث الرسالة.
