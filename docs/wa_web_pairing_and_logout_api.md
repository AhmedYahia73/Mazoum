# توثيق ربط الواتساب بالكود (Pairing Code) ومسح الجلسة (Logout)

## الإعدادات العامة (Base & Headers)

- **Base URL:** `https://mazoom.online`
- **Headers المطلوبة في جميع الطلبات:**

```http
Authorization: Bearer <TOKEN>
Accept: application/json
Content-Type: application/json
```

---

## 1. عرض الجلسات المسجلة (List Sessions)

- **Endpoint:** `GET /admin/wa_web/sessions`
- **الشرح:** يجلب كل جلسات الواتساب المسجلة في قاعدة البيانات مرتبة من الأحدث للأقدم.
- **URL Params:** لا يوجد.
- **Body:** لا يوجد.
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

## 2. بدء جلسة جديدة مع توليد كود الربط مباشرة (Start Session + Pairing Code)

- **Endpoint:** `POST /admin/wa_web/sessions/start`
- **الشرح:** يبدأ جلسة واتساب جديدة (أو يعيد تشغيل جلسة موجودة). عند تمرير `phone` مع الطلب، يولّد `pairing_code` (كود من 8 خانات) مباشرة مع بيانات الجلسة. عند عدم تمرير `phone` يجهز الـ QR Code.
- **URL Params:** لا يوجد.
- **Body (JSON):**

| الحقل | النوع | مطلوب؟ | القيود | الوصف |
| :--- | :--- | :--- | :--- | :--- |
| `session_key` | `string` | نعم | `alpha_dash`, max `100` | معرّف فريد للجلسة (مثل `test_session_2`) |
| `phone` | `string` | لا | max `30` | رقم الواتساب بكود الدولة بدون `+` أو مسافات (مثل `201034433148`) لتوليد `pairing_code` مباشرة |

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
    "created_by": 1,
    "created_at": "2026-12-16T21:18:03.000000Z",
    "updated_at": "2026-12-16T21:18:03.000000Z"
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

- **Error (`400 Bad Request` - Validation):**

```json
{
  "errors": {
    "session_key": ["The session key field is required."]
  }
}
```

- **Error (`500 Internal Server Error`):** عند فشل الاتصال بخدمة الواتساب أو حدوث خطأ داخلي.

---

## 3. طلب كود الربط برقم الهاتف (Request Pairing Code)

- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/pairing-code`
- **الشرح:** يطلب كود ربط (8 خانات) لربط رقم واتساب بالجلسة بدلاً من مسح الـ QR. لو الجلسة غير مبدوءة يقوم ببدئها تلقائياً وينتظر تجهيز الاتصال ثم يولّد الكود.
- **URL Params:**

| المعامل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `sessionKey` | `string` | نعم | معرّف الجلسة (مثل `test_session_2`) |

- **Body (JSON):**

| الحقل | النوع | مطلوب؟ | القيود | الوصف |
| :--- | :--- | :--- | :--- | :--- |
| `phone` | `string` | نعم | max `30` | رقم الواتساب بكود الدولة بدون `+` أو مسافات (مثل `201034433148`) |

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
    "pairing_code": "YR1BTD21"
  }
}
```

- **Error (`400 Bad Request`):**
  - لو `phone` غير مرسل أو غير صالح (أقل من 8 أرقام): `Valid phone number with country code is required`
  - لو الجلسة متصلة بالفعل: `Session is already connected`
  - أو Validation Error:

```json
{
  "errors": {
    "phone": ["The phone field is required."]
  }
}
```

### طريقة استخدام الكود من موبايل العميل / الأدمن
1. فتح واتساب ← **الأجهزة المرتبطة (Linked Devices)**
2. الضغط على **ربط جهاز (Link a Device)**
3. اختيار **الربط باستخدام رقم الهاتف بدلاً من ذلك (Link with phone number instead)**
4. إدخال الكود المكوّن من 8 خانات الراجع في `data.pairing_code`

---

## 4. متابعة حالة الجلسة بعد إدخال الكود (Get Session Status)

- **Endpoint:** `GET /admin/wa_web/sessions/{sessionKey}/status`
- **الشرح:** يُستدعى كل 2–3 ثوانٍ أثناء الربط (Polling) لمتابعة تغيّر الحالة (`connecting` ← `qr_ready` ← `connected` أو `disconnected`) ولجلب `pairing_code` أو `qr_base64` الحالي.
- **URL Params:**

| المعامل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `sessionKey` | `string` | نعم | معرّف الجلسة |

- **Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "status": true,
  "http_code": 200,
  "session": {
    "id": 5,
    "session_key": "test_session_2",
    "name": "Ahmed",
    "phone": "201034433148",
    "status": "connected",
    "qr_code": null,
    "last_connected_at": "2026-12-16T21:18:03.000000Z"
  },
  "data": {
    "session_key": "test_session_2",
    "state": "connected",
    "phone": "201034433148",
    "name": "Ahmed",
    "qr_raw": null,
    "qr_base64": null,
    "pairing_code": null
  }
}
```

- **Error (`404 / 500`):** لو الـ `sessionKey` غير موجود في قاعدة البيانات.

---

## 5. تسجيل الخروج ومسح ملفات الجلسة (Logout / Unlink Session)

- **Endpoint:** `POST /admin/wa_web/sessions/{sessionKey}/logout`
- **الشرح:** يفصل الجلسة من واتساب رسمياً (`sock.logout()`)، ويمسح مجلد ملفات المصادقة (auth session) من سيرفر Node.js، ويشيلها من الذاكرة. وفي قاعدة البيانات يحوّل حالتها إلى `disconnected` ويمسح الـ `qr_code`.
- **URL Params:**

| المعامل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `sessionKey` | `string` | نعم | معرّف الجلسة المراد فصلها ومسح ملفات ربطها |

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

> **ملاحظة:**
> `POST /logout` يفصل الواتساب ويمسح ملفات الجلسة من السيرفر لكنه يُبقي سجل الجلسة في قاعدة البيانات بحالة `disconnected` مع الشاتات والرسائل.
> لحذف الجلسة **نهائياً** من السيرفر وقاعدة البيانات معاً استخدم `DELETE /admin/wa_web/sessions/{sessionKey}` بالأسفل.

---

## 6. حذف الجلسة نهائياً من السيرفر وقاعدة البيانات (Delete Session)

- **Endpoint:** `DELETE /admin/wa_web/sessions/{sessionKey}`
- **الشرح:** يفصل الجلسة من واتساب ويمسح ملفات الربط من سيرفر Node.js (best-effort حتى لو الجلسة غير موجودة أو مفصولة مسبقاً على Node)، ثم **يحذف نهائياً** سجل الجلسة من جدول `wa_web_sessions` ومعه جميع الشاتات (`wa_web_chats`) والرسائل (`wa_web_messages`) المرتبطة بها.
- **URL Params:**

| المعامل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `sessionKey` | `string` | نعم | معرّف الجلسة المراد حذفها نهائياً |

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

- **Error (`404 Not Found`):**

```json
{
  "status": false,
  "http_code": 404,
  "message": "Session not found"
}
```

---

## ملخص سريع للـ Flow

1. `POST /admin/wa_web/sessions/{sessionKey}/pairing-code` ومعاه `{ "phone": "2010XXXXXXXX" }` ← اعرض `data.pairing_code`.
2. اعمل Polling على `GET /admin/wa_web/sessions/{sessionKey}/status` كل 2–3 ثواني لحد ما `data.state === "connected"`.
3. لفصل الرقم مع إبقاء سجل الجلسة والشاتات في DB: `POST /admin/wa_web/sessions/{sessionKey}/logout`.
4. لحذف الجلسة نهائياً من السيرفر و DB (ومعها الشاتات والرسائل): `DELETE /admin/wa_web/sessions/{sessionKey}`.
