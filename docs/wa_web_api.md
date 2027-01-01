# توثيق WhatsApp Web APIs (`/admin/wa_web/*`)

## الإعدادات العامة (Base & Headers)

- **Base URL:** `https://mazoom.online`
- **Headers المطلوبة في جميع الطلبات:**

```http
Authorization: Bearer <TOKEN>
Accept: application/json
Content-Type: application/json
```

---

## 1. جلب جميع الجلسات (List Sessions)

- **Endpoint:** `GET /admin/wa_web/sessions`
- **الشرح:** يعرض كل جلسات الواتساب المسجلة في النظام مرتبة من الأحدث للأقدم.
- **Params / Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "status": true,
  "data": [
    {
      "id": 1,
      "session_key": "test_session_1",
      "name": "Ahmed",
      "phone": "201206610346",
      "status": "connected",
      "qr_code": null,
      "last_connected_at": "2026-12-16T21:18:03.000000Z",
      "created_by": 1,
      "created_at": "2026-12-12T19:06:22.000000Z",
      "updated_at": "2026-12-16T21:18:03.000000Z"
    }
  ]
}
```

---

## 2. بدء جلسة جديدة أو تشغيلها (Start Session)

- **Endpoint:** `POST /admin/wa_web/sessions/start`
- **الشرح:** يبدأ جلسة واتساب جديدة (أو يعيد تشغيل جلسة موجودة). يمكن استخدامه للربط عبر QR، أو تمرير `phone` للحصول على `pairing_code` مباشرة.
- **Body (JSON):**

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `session_key` | string | نعم | معرّف فريد للجلسة (`alpha_dash`، بحد أقصى 100 حرف، مثل `test_session_1`) |
| `phone` | string | لا | اختياري (بحد أقصى 30 حرف). عند تمريره بكود الدولة بدون `+` يولّد `pairing_code` مباشرة |

- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "session": {
    "id": 5,
    "session_key": "test_session_2",
    "name": null,
    "phone": "201034433148",
    "status": "qr_ready",
    "qr_code": "data:image/png;base64,...",
    "last_connected_at": null,
    "created_by": 1
  },
  "data": {
    "session_key": "test_session_2",
    "state": "qr_ready",
    "phone": "201034433148",
    "name": null,
    "qr_raw": "...",
    "qr_base64": "data:image/png;base64,...",
    "pairing_code": "YR1BTD21"
  }
}
```

- **Error (`400 Bad Request`):** عند فشل التحقق من `session_key` أو `phone`.

---

## 3. طلب كود الربط برقم الهاتف (Request Pairing Code)

- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/pairing-code`
- **الشرح:** يطلب كود ربط (8 خانات) لربط رقم واتساب بالجلسة بدلاً من مسح الـ QR. لو الجلسة غير مبدوءة يقوم ببدئها تلقائياً ثم توليد الكود.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة (مثل `test_session_2`).
- **Body (JSON):**

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `phone` | string | نعم | رقم الواتساب بكود الدولة بدون `+` أو مسافات (مثل `201034433148`) |

- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "session": {
    "id": 5,
    "session_key": "test_session_2",
    "name": null,
    "phone": "201034433148",
    "status": "qr_ready",
    "qr_code": "data:image/png;base64,..."
  },
  "data": {
    "session_key": "test_session_2",
    "state": "qr_ready",
    "phone": "201034433148",
    "pairing_code": "YR1BTD21"
  }
}
```

- **Error (`400 Bad Request`):** لو الرقم غير صالح أو الجلسة متصلة بالفعل (`Session is already connected`).

---

## 4. متابعة حالة الجلسة والـ QR (Get Session Status)

- **Endpoint:** `GET /admin/wa_web/sessions/{sessionKey}/status`
- **الشرح:** يُستدعى كل 2–3 ثوانٍ أثناء الربط لمتابعة تغيّر الحالة (`connecting` ← `qr_ready` ← `connected` أو `disconnected`) والحصول على `qr_base64` أو `pairing_code`.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة.
- **Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "session": {
    "id": 1,
    "session_key": "test_session_1",
    "name": null,
    "phone": "201206610346",
    "status": "connected",
    "qr_code": null,
    "last_connected_at": "2026-12-16T21:18:03.000000Z"
  },
  "data": {
    "session_key": "test_session_1",
    "state": "connected",
    "phone": "201206610346",
    "name": null,
    "qr_raw": null,
    "qr_base64": null,
    "pairing_code": null
  }
}
```

---

## 5. تسجيل الخروج من الجلسة (Logout)

- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/logout`
- **الشرح:** يفصل الجلسة من واتساب ويمسح ملفات المصادقة الخاصة بها على السيرفر، وتتحول حالتها إلى `disconnected` مع بقاء سجل الجلسة والشاتات والرسائل في قاعدة البيانات.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة.
- **Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "status": true,
    "data": {
      "session_key": "test_session_1",
      "state": "disconnected"
    }
  }
}
```

---

## 5.1. حذف الجلسة نهائياً (Delete Session)

- **Endpoint:** `DELETE /admin/wa_web/sessions/{sessionKey}`
- **الشرح:** يفصل الجلسة من واتساب ويمسح ملفات المصادقة من سيرفر Node.js (best-effort)، ثم يحذف نهائياً سجل الجلسة من `wa_web_sessions` ومعه جميع الشاتات (`wa_web_chats`) والرسائل (`wa_web_messages`) المرتبطة بها.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة.
- **Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "message": "Session deleted successfully",
  "data": {
    "session_key": "test_session_1",
    "deleted": true,
    "node_logout": true
  }
}
```

- **Error (`404 Not Found`):** لو الجلسة غير موجودة في قاعدة البيانات.

---

## 6. جلب جميع المحادثات (Get Chats)

- **Endpoint:** `GET /admin/wa_web/sessions/{sessionKey}/chats`
- **الشرح:** يجلب قائمة المحادثات الخاصة بالجلسة مرتبة تنازلياً حسب `last_message_at` مع مزامنة الأرقام والأسماء من خدمة Node.js وحفظها في قاعدة البيانات.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة.
- **Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "data": [
    {
      "id": 1,
      "wa_web_session_id": 1,
      "jid": "201206610346@s.whatsapp.net",
      "phone": "201206610346",
      "name": "Ahmed",
      "unread_count": 2,
      "last_message": "أهلاً بك",
      "last_message_at": "2026-12-16T21:11:41.000000Z",
      "created_at": "2026-12-13T18:04:08.000000Z",
      "updated_at": "2026-12-16T21:19:23.000000Z"
    }
  ]
}
```

---

## 7. جلب رسائل محادثة معينة (Get Chat Messages)

- **Endpoint:** `GET /admin/wa_web/sessions/{sessionKey}/chats/{jid}/messages`
- **الشرح:** يجلب رسائل محادثة محددة مرتبة تصاعدياً حسب وقت الرسالة.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة.
  - `jid` (string، مطلوب): معرّف المحادثة (مثل `201206610346@s.whatsapp.net` أو `35910993330409@lid` أو رقم الهاتف مباشرة `201206610346`).
- **Query Params:**
  - `limit` (integer، اختياري، الافتراضي `50`): عدد الرسائل المطلوب جلبها.
- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "jid": "201206610346@s.whatsapp.net",
  "data": [
    {
      "id": 101,
      "wa_web_session_id": 1,
      "wa_web_chat_id": 1,
      "message_id": "3EB0...",
      "jid": "201206610346@s.whatsapp.net",
      "from_me": false,
      "sender_phone": "201206610346",
      "message_type": "text",
      "body": "السلام عليكم",
      "media_url": null,
      "status": "received",
      "message_timestamp": "2026-12-16T21:04:23.000000Z"
    }
  ]
}
```

---

## 8. إرسال رسالة (Send Message)

- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/messages/send`
- **الشرح:** يرسل رسالة نصية أو وسائط (صورة، فيديو، ملف) من الجلسة المتصلة إلى رقم أو `jid`. يدعم إرسال ملف مباشر عبر `multipart/form-data` (حقل `file`) أو تمرير رابط عبر `media_url`.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة.
- **Body (`JSON` أو `multipart/form-data` عند رفع ملف):**

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `to` | string | نعم | رقم الهاتف (مثل `201034433148`) أو الـ `jid` الكامل |
| `type` | string | لا (افتراضي `text`) | نوع الرسالة: `text` أو `image` أو `video` أو `audio` أو `document` |
| `text` | string | مطلوب لو `type=text` | نص الرسالة |
| `file` | file | مطلوب لو `type=image/video/audio/document` (أو `media_url`) | رفع ملف مباشر (بحد أقصى 25MB) |
| `media_url` | url | مطلوب لو `type=image/video/audio/document` (أو `file`) | رابط مباشر للملف |
| `ptt` | boolean | لا (افتراضي `true` مع `audio`) | `true` لإرسال الصوت كـ ريكورد (Voice Note) في واتساب، أو `false` كملف صوتي |
| `caption` | string | لا | وصف مرفق مع الصورة/الفيديو/الملف |
| `file_name` | string | لا | اسم الملف عند إرسال `document` (يؤخذ تلقائياً من اسم الملف المرفوع إذا لم يُمرر) |

- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "message_id": "3EB0...",
    "jid": "201034433148@s.whatsapp.net",
    "from_me": true,
    "sender_phone": "201034433148",
    "message_type": "text",
    "body": "مرحباً",
    "status": "sent",
    "timestamp": 1781124730
  }
}
```

---

## 9. رفض مكالمة واردة (Reject Call)

- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/calls/reject`
- **الشرح:** يرفض مكالمة واتساب واردة باستخدام بيانات المكالمة الواردة من حدث `call`.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة.
- **Body (JSON):**

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `call_id` | string | نعم | معرّف المكالمة |
| `call_from` | string | نعم | رقم أو `jid` المتصل |

- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "status": true,
    "data": {
      "ok": true
    }
  }
}
```

---

## 10. إنشاء لينك مكالمة وإرساله (Create Call Link)

- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/calls/link`
- **الشرح:** ينشئ لينك مكالمة واتساب (صوت أو فيديو) من الرقم المربوط بالجلسة، ويرسله تلقائياً كرسالة للعميل. العميل يضغط على اللينك فيدخل المكالمة، وأنت تدخلها من نفس اللينك على تليفونك أو واتساب ديسكتوب.
- **ملاحظة:** الجلسة لازم تكون `connected`. الصوت والفيديو بيتنقلوا داخل تطبيق واتساب نفسه، مش من المتصفح.
- **URL Params:**
  - `sessionKey` (string، مطلوب): معرّف الجلسة.
- **Body (JSON):**

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `to` | string | نعم لو `send=true` | رقم العميل بكود الدولة (مثل `201034433148`) أو الـ `jid` |
| `type` | string | لا (افتراضي `audio`) | نوع المكالمة: `audio` أو `video` |
| `message` | string | لا | نص يُرسل قبل اللينك (مثل `اضغط على اللينك للانضمام للمكالمة`) |
| `send` | boolean | لا (افتراضي `true`) | `false` = ينشئ اللينك ويرجعه فقط بدون إرسال رسالة |

- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "session_key": "test_session_2",
    "type": "audio",
    "token": "AbCdEf123456",
    "link": "https://call.whatsapp.com/voice/AbCdEf123456",
    "to": "201034433148@s.whatsapp.net",
    "message": {
      "message_id": "3EB0...",
      "jid": "201034433148@s.whatsapp.net",
      "from_me": true,
      "message_type": "text",
      "body": "اضغط على اللينك للانضمام للمكالمة\nhttps://call.whatsapp.com/voice/AbCdEf123456",
      "status": "sent",
      "timestamp": 1781124730
    }
  }
}
```

- **Error (`400 Bad Request`):** لو `to` مش موجود مع `send=true`، أو الجلسة مش متصلة (`Session is not connected`).
