# توثيق مكالمات الصوت والفيديو للإدارة والموظفين (Admin & Employee Calls)
# Admin & Employee Support Calls Contract + Pusher Auth

هذا الملف يوثق **التعديلات الجديدة والعقد الكامل** الخاص بمكالمات لوحة التحكم (الأدمن العام والموظفين) مع العملاء عبر **Agora.io** وقنوات **Pusher**، شاملاً الصلاحيات، الهيدرز، الـ Body، الـ Params، أمثلة `cURL`، واستجابات النجاح والأخطاء.

---

## 🔧 1. ملخص التعديلات التي تم تنفيذها (Changelog)

1. **جدول تتبع المكالمات (`user_calls`) وخدمة `UserCallService`:**
   - تتبع حالة كل مكالمة (`ringing`, `accepted`, `ended`, `rejected`, `missed`, `busy`, `cancelled`) وصلاحيتها (3600 ثانية).
   - **منع تضارب UID في Agora:** العميل يحصل على `uid = user.id`، بينما يحصل **الأدمن العام** على `uid = 100000000 + admin.id` و**الموظف** على `uid = 200000000 + employee.id`.
   - **توحيد استجابة الـ API:** جميع استجابات `call/start` و `call/token` ترجع حقول Agora الأربعة داخل كائن `data` (`app_id`, `channel_name`, `token`, `uid`).
   - **Idempotency:** تكرار `call/end` يرجع `200 OK` بدون أخطاء وبدون تكرار بث الحدث.
   - **مهلة الرنين التلقائية:** المكالمات التي تبقى في حالة `ringing` أكثر من `60` ثانية تُغلق تلقائياً كـ `missed`.
2. **صلاحيات الموظف (`employee`):**
   - في `call/start` و `call/token` و `call/end`، يتحقق النظام أن العميل تابع لفعاليات الموظف (`Events.assistant_id === Auth::user()->id`) وإلا يرجع `403 Forbidden`.
3. **إصلاح `POST /api/broadcasting/auth`:**
   - إجبار التوقيع عبر `Pusher` وإرجاع `{"auth": "PUSHER_APP_KEY:GENERATED_SIGNATURE"}` دائماً (بدلاً من `true`).
   - التحقق من صلاحية الأدمن/الموظف قبل منح Auth لقناة `private-user-chat.{user_id}` أو `private-admin-user-chat`.

---

## 📌 2. الهيدرز المشتركة (Common Headers)

| Header | النوع | مطلوب | الوصف | مثال |
|---|---|---|---|---|
| `Authorization` | String | **نعم** | توكن Sanctum للأدمن أو الموظف | `Bearer 15\|b8e39d...` |
| `Accept` | String | **نعم** | صيغة JSON | `application/json` |
| `Content-Type` | String | **نعم** | صيغة الطلب | `application/json` |

---

## 🔐 3. مصادقة قناة Pusher الخاصة للإدارة

### `POST /api/broadcasting/auth`

- **Full URL:** `https://mazoom.online/api/broadcasting/auth`
- **القنوات المسموحة:**
  - `private-user-chat.{user_id}` (للأدمن العام دائماً؛ وللموظف فقط لعملاء فعالياته)
  - `private-admin-user-chat` (للأدمن العام والموظف)
- **Body:**
  ```json
  {
    "channel_name": "private-user-chat.42",
    "socket_id": "12345.67890"
  }
  ```
- **Success Response (`200 OK`):**
  ```json
  {
    "auth": "239duDE3289768hggdorkxsmFS234521:db41d236a45d78d24ec977a2fa306892a713cbd385fa598600f008c768fec0a1"
  }
  ```
- **Error Responses:** `401` (غير مصادق) | `403` (موظف يحاول الاشتراك في قناة عميل غير مسند إليه) | `422` (بيانات ناقصة أو `socket_id` غير صالح).

---

## 📞 4. واجهات المكالمات للأدمن والموظف

### 1) بدء مكالمة من الإدارة للعميل (Start Call to User)

- **Endpoint:** `POST /api/admin/user_chat/call/start` *(أو `POST /admin/user_chat/call/start` للوحة الويب)*
- **Body:**
  | الحقل | النوع | مطلوب | القيم المسموحة | الوصف |
  |---|---|---|---|---|
  | `user_id` | Integer | **نعم** | موجود في `users.id` | معرّف العميل المراد الاتصال به |
  | `call_type` | String | اختياري (افتراضي `voice`) | `voice` \| `video` | نوع المكالمة |
- **Success Response (`200 OK`):**
  ```json
  {
    "status": true,
    "data": {
      "app_id": "AGORA_APP_ID",
      "channel_name": "call_u42_1796164049_8697",
      "token": "006...",
      "uid": 100000001
    }
  }
  ```
- **Error Responses:**
  - `401`: `{ "status": false, "message": "Unauthenticated." }`
  - `403`: `{ "status": false, "message": "غير مصرح لك بالاتصال بهذا المستخدم حيث أنه ليس ضمن الفعاليات المسندة إليك." }`
  - `409`: `{ "status": false, "message": "المستخدم مشغول حالياً في مكالمة أخرى / User is currently busy in another call." }`
  - `422`: `{ "status": false, "message": "The user id field is required." }`

#### مثال cURL:
```bash
curl -X POST "https://mazoom.online/api/admin/user_chat/call/start" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_ADMIN_SANCTUM_TOKEN" \
  -d '{"user_id":42,"call_type":"voice"}'
```

---

### 2) قبول مكالمة واردة من العميل (Accept Call / Get Token)

- **Endpoint:** `POST /api/admin/user_chat/call/token` *(أو `POST /admin/user_chat/call/token`)*
- **Body:**
  | الحقل | النوع | مطلوب | الوصف |
  |---|---|---|---|
  | `channel_name` | String | **نعم** | اسم القناة المستلم في `user_call_event` *(لا يُشترط إرسال `user_id` — السيرفر يربطه تلقائياً بجدول `user_calls`)* |
- **Success Response (`200 OK`):**
  ```json
  {
    "status": true,
    "data": {
      "app_id": "AGORA_APP_ID",
      "channel_name": "call_u42_1796164049_8697",
      "token": "006...",
      "uid": 100000001
    }
  }
  ```
- **Error Responses:** `401` | `403` (موظف غير مخوّل) | `404` (مكالمة غير موجودة أو منتهية/مغلقة) | `422` (`channel_name` مفقود).

#### مثال cURL:
```bash
curl -X POST "https://mazoom.online/api/admin/user_chat/call/token" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_ADMIN_SANCTUM_TOKEN" \
  -d '{"channel_name":"call_u42_1796164049_8697"}'
```

---

### 3) إنهاء، رفض، أو إلغاء المكالمة (End / Reject / Cancel)

- **Endpoint:** `POST /api/admin/user_chat/call/end` *(أو `POST /admin/user_chat/call/end`)*
- **Idempotency:** تكرار الاستدعاء يرجع `200 OK` بدون خطأ وبدون تكرار الحدث.
- **Body:**
  | الحقل | النوع | مطلوب | القيم المسموحة |
  |---|---|---|---|
  | `channel_name` | String | **نعم** | اسم قناة المكالمة |
  | `reason` | String | اختياري (افتراضي `ended`) | `ended` \| `rejected` \| `missed` \| `busy` \| `cancelled` |
- **Success Response (`200 OK`):**
  ```json
  {
    "status": true,
    "data": {
      "channel_name": "call_u42_1796164049_8697",
      "status": "ended"
    }
  }
  ```

#### مثال cURL:
```bash
curl -X POST "https://mazoom.online/api/admin/user_chat/call/end" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer YOUR_ADMIN_SANCTUM_TOKEN" \
  -d '{"channel_name":"call_u42_1796164049_8697","reason":"ended"}'
```

---

## 📡 5. الأحداث اللحظية في لوحة التحكم (`user_call_event`)

تُبث أحداث المكالمات على القناة العامة للوحة التحكم `admin-user-chat` وعلى قناة العميل الخاصة `private-user-chat.{user_id}`:

- **`incoming`:**
  ```json
  {
    "action": "incoming",
    "user_id": 42,
    "channel_name": "call_u42_1796164049_8697",
    "call_type": "voice",
    "caller_name": "أحمد الشمري"
  }
  ```
- **`accepted`:**
  ```json
  {
    "action": "accepted",
    "user_id": 42,
    "channel_name": "call_u42_1796164049_8697",
    "call_type": "voice"
  }
  ```
- **`ended` / `rejected` / `cancelled` / `missed` / `busy`:**
  ```json
  {
    "action": "ended",
    "user_id": 42,
    "channel_name": "call_u42_1796164049_8697"
  }
  ```
