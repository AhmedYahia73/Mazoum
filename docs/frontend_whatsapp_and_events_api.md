# توثيق Frontend — تعديلات قوالب الأحداث، شات ميتا، مكالمات ميتا، وواتساب ويب (QR + Realtime)

**Base URL:** `https://mazoom.online`  
**Authentication Header (لجميع الـ Admin APIs):**
```http
Authorization: Bearer <ADMIN_TOKEN>
Accept: application/json
Content-Type: application/json
```

> **ملاحظة مهمة:** في جميع الـ Endpoints التي تستقبل `phone_numer_id`، القيمة المطلوبة هي **`id` الصف في جدول `new_settings`** (مثل `7` أو `9` أو `10`)، وليس الـ Meta Phone Number ID الخام.

---

## 1. تعديلات الأحداث (`events`) وإرسال الدعوات (`send_event_users`)

### ما تم تعديله في الـ Backend
1. إضافة حقلين اختياريين في جدول `events`:
   - `template_name` (`string | null`): اسم قالب واتساب مخصص للحدث.
   - `template_type` (`"image" | "pdf" | "video" | null`): نوع القالب المخصص للحدث.
2. عند الإرسال عبر `POST /admin/send_event_users`:
   - **أولوية تحديد النوع (`type`):**
     1. `events.template_type` (إذا كان موجوداً)
     2. `$request->type` (إذا لم يكن `template_type` موجوداً)
     3. `events.send_type` (إذا لم يكن الاثنان موجودين، والافتراضي `image`)
   - **أولوية تحديد اسم القالب:**
     1. `events.template_name` (إذا كان غير فارغ)
     2. القالب الافتراضي الموجود حسب النوع (`wedding_data_v25` أو `wedding__pdf` أو `wedding__video`)
   - يتم الإرسال بنفس المتغيرات الـ 7 (`name`, `title`, `date` ميلادي، `date` هجري، `address`, `time`, `users_count`) والميديا (`file` / `pdf` / `video`).

### استخدام الحقول في إنشاء/تعديل الحدث
- **Endpoints:** `POST /admin/events` | `PUT /admin/events/{id}`
- **الحقول الإضافية في Body:**
```json
{
  "template_name": "custom_wedding_tpl",
  "template_type": "image"
}
```
- القيم المسموحة لـ `template_type`: `"image"`, `"pdf"`, `"video"` أو `null`.

### إرسال دعوات المستخدمين
- **Endpoint:** `POST /admin/send_event_users`
- **Body:**
```json
{
  "event_id": 120,
  "phone_setting_id": 7,
  "type": "image",
  "users": [
    { "id": 501, "users_count": 2 }
  ]
}
```
- `type` أصبح `nullable|in:image,video,pdf`.

---

## 2. شات ميتا الموازي بحالات الرسائل (`watts_chat_meta`)

### لماذا تم إنشاؤه؟
- Meta Cloud API لا توفر `GET` API لجلب المحادثات من سيرفراتها مباشرة، بل ترسل كل التحديثات عبر Webhook.
- الـ Endpoint القديم `GET /admin/watts_chat` ما زال يعمل كما هو بدون تغيير.
- الـ Endpoint الجديد الموازي `GET /admin/watts_chat_meta` يعرض نفس المحادثة **مدعومة بحالة ميتا الفعلية** (`sent`, `delivered`, `read`, `failed`, `received`)، التواريخ، نوع الرسالة، اسم القالب، وتفاصيل الخطأ إن وجد.

### جلب المحادثة بحالة ميتا
- **Endpoint:** `GET /admin/watts_chat_meta`
- **Query Params:**
  - `phone` (required): رقم العميل (مثال: `201034433148`)
  - `phone_numer_id` (required): `id` من جدول `new_settings` (مثال: `7`)

- **Response (`200 OK`):**
```json
{
  "status": "success",
  "source": "meta_webhook_sync",
  "phone": "201034433148",
  "phone_numer_id": "1339856122553736",
  "data": [
    {
      "id": 132072,
      "message_id": "wamid.HBgMMjAxMDM0NDMzMTQ4...",
      "phone": "201034433148",
      "name": "سعيد",
      "direction": "outgoing",
      "is_sent_by_me": true,
      "message_type": "template",
      "message": "message",
      "template_name": "message",
      "status": "read",
      "status_ar": "تمت القراءة",
      "sent_at": "2026-12-12 19:00:01",
      "delivered_at": "2026-12-12 19:00:03",
      "read_at": "2026-12-12 19:01:10",
      "failed_at": null,
      "error_code": null,
      "error_message": null,
      "event_id": null,
      "event_user_id": null,
      "phone_numer_id": "1339856122553736",
      "meta_payload": {},
      "created_at": "2026-12-10 14:47:18",
      "updated_at": "2026-12-12 19:01:10"
    }
  ]
}
```

### قيم `status` و `status_ar`:
- `sent` -> `تم الإرسال (وصلت ميتا)`
- `delivered` -> `تم التسليم`
- `read` -> `تمت القراءة`
- `failed` -> `فشل الإرسال` (مع `error_code` و `error_message`)
- `received` -> `رسالة واردة` (`direction: "incoming"`)

---

## 3. مكالمات واتساب عبر Meta Calling API (`/admin/whatsapp_call/*`)

> **تنبيهات هامة لـ Meta Calling:**
> - **Business-Initiated Calls (السيستم يتصل بالعميل):** غير مدعومة من ميتا لأرقام مصر (`+20`)، وتتطلب في الدول المدعومة أن يكون الرقم Cloud API خالصاً (غير مربوط بتطبيق الموبايل Coexistence) وبحد إرسال لا يقل عن `2,000` عميل، مع موافقة العميل المسبقة وتمرير WebRTC SDP Offer.
> - **User-Initiated Calls (العميل يتصل بالسيستم):** مدعومة ويمكن تفعيلها عبر `enable` مع `callback_permission_status: "DISABLED"`.

### 3.1 فحص إذن الاتصال بالعميل
- **Endpoint:** `GET /admin/whatsapp_call/permission`
- **Query Params:** `phone` (required), `phone_numer_id` (required)
- **Response (`200 OK`):**
```json
{
  "status": true,
  "http_code": 200,
  "data": {
    "messaging_product": "whatsapp",
    "permission": { "status": "no_permission" },
    "actions": [
      {
        "action_name": "send_call_permission_request",
        "can_perform_action": true
      }
    ]
  }
}
```

### 3.2 تفعيل ميزة المكالمات على الرقم
- **Endpoint:** `POST /admin/whatsapp_call/enable`
- **Body:**
```json
{
  "phone_numer_id": 9,
  "status": "ENABLED",
  "call_icon_visibility": "DEFAULT",
  "callback_permission_status": "DISABLED"
}
```
*(الحقول بعد `phone_numer_id` اختيارية).*

### 3.3 إرسال قالب طلب إذن الاتصال للعميل
- **Endpoint:** `POST /admin/whatsapp_call/request_permission`
- **Body:**
```json
{
  "phone": "201206610346",
  "phone_numer_id": 7,
  "template_name": "request_call_permission",
  "language": "ar",
  "components": []
}
```

### 3.4 بدء مكالمة صادرة (`connect`)
- **Endpoint:** `POST /admin/whatsapp_call/connect`
- **Body:**
```json
{
  "phone": "201206610346",
  "phone_numer_id": 7,
  "session": {
    "sdp_type": "offer",
    "sdp": "v=0\r\no=- ..."
  }
}
```

### 3.5 إدارة مكالمة قائمة (`pre_accept` / `accept` / `reject` / `terminate`)
- **Endpoint:** `POST /admin/whatsapp_call/action`
- **Body:**
```json
{
  "phone_numer_id": 7,
  "call_id": "wacid.xxx",
  "action": "accept",
  "session": {
    "sdp_type": "answer",
    "sdp": "v=0\r\no=- ..."
  }
}
```

---

## 4. نظام WhatsApp Web (QR Scan + كل المحادثات + Realtime)

هذا النظام يتيح للأدمن مسح **QR Code** من تطبيق واتساب (الأجهزة المرتبطة / Linked Devices)، ثم فتح كل المحادثات وسجل الرسائل والإرسال والاستقبال لحظياً (Real-time).

> **ملاحظة:** المكالمات الصوتية عبر QR-linked WhatsApp Web غير مدعومة في بروتوكول واتساب ويب نفسه؛ المتاح هو استقبال إشعار المكالمة الواردة عبر Socket.IO (`call`) ورفضها عبر `calls/reject`.

### خطوات التنفيذ في الـ Frontend:
1. **بدء جلسة وجلب الـ QR Code:**
   - استدعِ `POST /admin/wa_web/sessions/start` بـ `session_key` فريد (مثلاً `admin_1` أو `mazoom_main`).
   - اعرض شاشة انتظار ثم استدعِ `GET /admin/wa_web/sessions/{sessionKey}/status` كل 2–3 ثوانٍ (أو استمع لحدث `qr` عبر Socket.IO) حتى تصبح `status === "qr_ready"`.
   - اعرض `qr_code` (أو `data.qr_base64`) مباشرة داخل `<img src={qr_code} />`.
2. **الاتصال بـ Socket.IO للـ Realtime:**
   - اتصل بسيرفر `whatsapp-web-service` عبر `socket.io-client` وأرسل:
     ```js
     socket.emit('join_session', sessionKey);
     ```
   - استمع للأحداث التالية:
     - `qr`: يحتوي على `qr_base64` الجديد.
     - `connection.update`: عند نجاح المسح يصبح `state: "connected"` ومعه `phone` و `name`.
     - `history.synced`: إشعار باكتمال مزامنة المحادثات القديمة (`chats_count`).
     - `chats.upsert`: تحديث قائمة المحادثات.
     - `messages.upsert`: وصول رسالة جديدة أو مرسلة لحظياً (`messages[]`).
     - `messages.update`: تحديث حالة الرسالة لحظياً (`sent`, `delivered`, `read`, `failed`).
     - `call`: إشعار بمكالمة واردة.
3. **عرض قائمة المحادثات ورسائل أي محادثة:**
   - عند `state === "connected"`، استدعِ `GET /admin/wa_web/sessions/{sessionKey}/chats` لعرض كل المحادثات.
   - عند اختيار محادثة، استدعِ `GET /admin/wa_web/sessions/{sessionKey}/chats/{jid}/messages?limit=50`.
4. **الإرسال اللحظي:**
   - استدعِ `POST /admin/wa_web/sessions/{sessionKey}/messages/send`.

---

### مرجع Endpoints الـ WhatsApp Web (`/admin/wa_web/*`)

#### 4.1 قائمة الجلسات
- **Endpoint:** `GET /admin/wa_web/sessions`
- **Response (`200 OK`):**
```json
{
  "status": true,
  "data": [
    {
      "id": 1,
      "session_key": "test_session_1",
      "name": "Mazoum",
      "phone": "201034433148",
      "status": "qr_ready",
      "qr_code": "data:image/png;base64,...",
      "last_connected_at": null
    }
  ]
}
```

#### 4.2 بدء جلسة جديدة
- **Endpoint:** `POST /admin/wa_web/sessions/start`
- **Body:**
```json
{
  "session_key": "test_session_1"
}
```
*(يجب أن يكون `alpha_dash` وبحد أقصى 100 حرف).*

#### 4.3 فحص حالة الجلسة والـ QR
- **Endpoint:** `GET /admin/wa_web/sessions/{sessionKey}/status`
- **Response (`200 OK`):**
```json
{
  "status": true,
  "http_code": 200,
  "session": {
    "id": 1,
    "session_key": "test_session_1",
    "status": "qr_ready",
    "qr_code": "data:image/png;base64,..."
  },
  "data": {
    "session_key": "test_session_1",
    "state": "qr_ready",
    "phone": null,
    "name": null,
    "qr_raw": "2@...",
    "qr_base64": "data:image/png;base64,..."
  }
}
```

#### 4.4 تسجيل الخروج من الجلسة
- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/logout`

#### 4.5 جلب جميع المحادثات
- **Endpoint:** `GET /admin/wa_web/sessions/{sessionKey}/chats`
- **Response (`200 OK`):**
```json
{
  "status": true,
  "http_code": 200,
  "data": [
    {
      "id": 10,
      "wa_web_session_id": 1,
      "jid": "201206610346@s.whatsapp.net",
      "phone": "201206610346",
      "name": "Ahmed",
      "unread_count": 2,
      "last_message": "أهلاً بك",
      "last_message_at": "2026-12-12 21:10:00"
    }
  ]
}
```

#### 4.6 جلب رسائل محادثة معينة
- **Endpoint:** `GET /admin/wa_web/sessions/{sessionKey}/chats/{jid}/messages?limit=50`
  *(يمكن تمرير `jid` مثل `201206610346@s.whatsapp.net` أو رقم الهاتف مباشرة `201206610346`).*
- **Response (`200 OK`):**
```json
{
  "status": true,
  "http_code": 200,
  "jid": "201206610346@s.whatsapp.net",
  "data": [
    {
      "id": 101,
      "message_id": "3EB0...",
      "jid": "201206610346@s.whatsapp.net",
      "from_me": false,
      "sender_phone": "201206610346",
      "message_type": "text",
      "body": "السلام عليكم",
      "media_url": null,
      "status": "received",
      "message_timestamp": "2026-12-12 21:10:00"
    }
  ]
}
```

#### 4.7 إرسال رسالة (نص أو ميديا)
- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/messages/send`
- **Body (نص):**
```json
{
  "to": "201206610346",
  "type": "text",
  "text": "أهلاً بك من معزوم"
}
```
- **Body (صورة / فيديو / PDF):**
```json
{
  "to": "201206610346",
  "type": "image",
  "media_url": "https://mazoom.online/images/sample.jpg",
  "caption": "دعوة خاصة",
  "file_name": "invite.pdf"
}
```
*(القيم المسموحة لـ `type`: `"text"`, `"image"`, `"video"`, `"document"`).*

#### 4.8 رفض مكالمة واردة
- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/calls/reject`
- **Body:**
```json
{
  "call_id": "CALL_ID_FROM_SOCKET",
  "call_from": "201206610346"
}
```
