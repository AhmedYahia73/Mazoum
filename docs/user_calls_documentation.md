# توثيق مكالمات الصوت والفيديو للعميل (User Calls & Pusher Auth)
# Customer Support Voice & Video Calls Contract (Flutter App)

هذا الملف يوثق **التعديلات الجديدة والعقد الكامل (API Contract)** الخاص بمكالمات الدعم الفني للعميل (Voice & Video) عبر **Agora.io** ومصادقة قناة **Pusher** الخاصة، شاملاً الهيدرز، الـ Body، الـ Params، استجابات النجاح والأخطاء، أمثلة `cURL`، وخطة الاختبار.

---

## 🔧 1. ملخص التعديلات التي تم تنفيذها (Changelog)

1. **إصلاح مصادقة Pusher للقنوات الخاصة (`POST /api/broadcasting/auth`):**
   - تم إجبار التوقيع عبر محرك `Pusher` مباشرة وإرجاع `{"auth": "PUSHER_APP_KEY:GENERATED_SIGNATURE"}` بدلاً من `true`.
   - يدعم كلاً من الهيدر `token` أو `Authorization: Bearer`.
   - يمنع العميل من الاشتراك إلا في قناته الخاصة فقط (`private-user-chat.{authenticated_user_id}`) ويرجع `403` لغيرها و `401` لغياب/عدم صحة التوكن.
2. **تتبع حالة المكالمات في قاعدة البيانات (`user_calls`):**
   - تخزين كل مكالمة (`ringing`, `accepted`, `ended`, `rejected`, `missed`, `busy`, `cancelled`) مع `expires_at` (3600 ثانية).
   - **منع تزوير هوية المتصل:** المسارات الخاصة بالعميل تعتمد حصرياً على المستخدم المصادق من التوكن وتُهمل أي `user_id` مرسل من التطبيق.
   - **Idempotency & Single Broadcast:** تكرار طلب الإنهاء/الإلغاء لا يُحدث خطأ ولا يكرر بث الحدث اللحظي؛ وتُبث كل حالة مرة واحدة فقط لكل انتقال حالة.
   - **توحيد هيكل الاستجابة (`data` wrapper):** جميع مسارات المكالمات ترجع بيانات Agora الأربعة داخل `data` (`app_id`, `channel_name`, `token`, `uid`) دون كشف `AGORA_APP_CERTIFICATE`.
   - **منع تضارب UID في Agora:** العميل يأخذ `uid = user.id` بينما يأخذ الأدمن/الموظف UID مختلفاً (`100000000 + id` للأدمن، `200000000 + id` للموظف).
   - **الخصوصية:** يتم بث `user_call_event` على القناة الخاصة `private-user-chat.{user_id}` فقط (وليس قناة عامة للعملاء) + قناة الدعم `admin-user-chat`.

---

## 📌 2. الهيدرز المشتركة (Common Headers)

| Header | النوع | مطلوب | الوصف | مثال |
|---|---|---|---|---|
| `token` | String | **نعم** (أو `Authorization`) | توكن العميل العائد من تسجيل الدخول | `cust_token_42` |
| `Authorization` | String | بديل | توكن Bearer (يدعم Sanctum أو توكن العميل) | `Bearer cust_token_42` |
| `Accept` | String | **نعم** | صيغة JSON | `application/json` |
| `Content-Type` | String | **نعم** | صيغة الطلب | `application/json` |

---

## 🔐 3. مصادقة قناة Pusher الخاصة

### `POST /api/broadcasting/auth`

- **Full URL:** `https://mazoom.online/api/broadcasting/auth`
- **Channel Name (المسموح للعميل فقط):** `private-user-chat.{authenticated_user_id}`
- **Body (JSON أو form-urlencoded):**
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
- **Error Responses:**
  - `401`: `{ "status": false, "message": "Unauthenticated." }`
  - `403`: `{ "status": false, "message": "Forbidden: you are not authorized to subscribe to this channel." }`
  - `422`: `{ "status": false, "message": "The channel name field is required." }`

#### مثال cURL:
```bash
curl -X POST "https://mazoom.online/api/broadcasting/auth" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "token: YOUR_USER_TOKEN" \
  -d '{"channel_name":"private-user-chat.42","socket_id":"12345.67890"}'
```

---

## 📞 4. واجهات المكالمات للعميل (Customer Call APIs)

### 1) بدء مكالمة صادرة للدعم الفني (Start Call)

- **Endpoint:** `POST /api/user/user_chat/call/start`
- **Body:**
  | الحقل | النوع | مطلوب | القيم المسموحة | الوصف |
  |---|---|---|---|---|
  | `call_type` | String | اختياري (افتراضي `voice`) | `voice` \| `video` | نوع المكالمة (صوتية أو فيديو) |
  *(ملاحظة: لا ترسل `user_id` — السيرفر يحدد المستخدم من التوكن فقط).*
- **Success Response (`200 OK`):**
  ```json
  {
    "status": true,
    "data": {
      "app_id": "AGORA_APP_ID",
      "channel_name": "call_u42_1796164049_8697",
      "token": "006...",
      "uid": 42
    }
  }
  ```
- **Error Responses:**
  - `401`: `{ "status": false, "message": "Unauthenticated." }`
  - `403`: `{ "status": false, "message": "Forbidden: customer account required." }`
  - `409`: `{ "status": false, "message": "المستخدم مشغول حالياً في مكالمة أخرى / User is currently busy in another call." }`
  - `422`: `{ "status": false, "message": "The selected call type is invalid." }`

#### مثال cURL:
```bash
curl -X POST "https://mazoom.online/api/user/user_chat/call/start" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "token: YOUR_USER_TOKEN" \
  -d '{"call_type":"voice"}'
```

---

### 2) قبول مكالمة واردة والحصول على توكن (Accept Call / Get Token)

- **Endpoint:** `POST /api/user/user_chat/call/token`
- **Body:**
  | الحقل | النوع | مطلوب | الوصف |
  |---|---|---|---|
  | `channel_name` | String | **نعم** | اسم القناة الوارد في حدث `user_call_event` |
- **Success Response (`200 OK`):**
  ```json
  {
    "status": true,
    "data": {
      "app_id": "AGORA_APP_ID",
      "channel_name": "call_u42_1796164049_8697",
      "token": "006...",
      "uid": 42
    }
  }
  ```
- **Error Responses:**
  - `401`: `{ "status": false, "message": "Unauthenticated." }`
  - `403`: `{ "status": false, "message": "غير مصرح لك بالوصول لهذه المكالمة / Forbidden." }`
  - `404`: `{ "status": false, "message": "المكالمة غير موجودة / Call not found." }` (أو منتهية/مغلقة)
  - `422`: `{ "status": false, "message": "The channel name field is required." }`

#### مثال cURL:
```bash
curl -X POST "https://mazoom.online/api/user/user_chat/call/token" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "token: YOUR_USER_TOKEN" \
  -d '{"channel_name":"call_u42_1796164049_8697"}'
```

---

### 3) إنهاء، رفض، إلغاء، أو تسجيل مكالمة فائتة (End / Reject / Cancel / Missed)

- **Endpoint:** `POST /api/user/user_chat/call/end`
- **Idempotency:** استدعاء هذا المسار أكثر من مرة لنفس المكالمة يرجع `200 OK` بدون أي خطأ وبدون تكرار بث الحدث.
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
      "status": "cancelled"
    }
  }
  ```
- **Error Responses:**
  - `401`: `{ "status": false, "message": "Unauthenticated." }`
  - `403`: `{ "status": false, "message": "غير مصرح لك بالوصول لهذه المكالمة / Forbidden." }`
  - `404`: `{ "status": false, "message": "المكالمة غير موجودة / Call not found." }`
  - `422`: `{ "status": false, "message": "The selected reason is invalid." }`

#### مثال cURL:
```bash
curl -X POST "https://mazoom.online/api/user/user_chat/call/end" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -H "token: YOUR_USER_TOKEN" \
  -d '{"channel_name":"call_u42_1796164049_8697","reason":"cancelled"}'
```

---

## 📡 5. الأحداث اللحظية للمكالمات (Realtime `user_call_event`)

- **Channel:** `private-user-chat.{user_id}`
- **Event Name:** `user_call_event`

### 1) مكالمة واردة (`incoming`):
```json
{
  "action": "incoming",
  "user_id": 42,
  "channel_name": "call_u42_1796164049_8697",
  "call_type": "voice",
  "caller_name": "الدعم الفني"
}
```

### 2) قبول المكالمة (`accepted`):
```json
{
  "action": "accepted",
  "user_id": 42,
  "channel_name": "call_u42_1796164049_8697",
  "call_type": "voice"
}
```

### 3) إنهاء / رفض / إلغاء / فائتة / مشغول:
```json
{
  "action": "ended",
  "user_id": 42,
  "channel_name": "call_u42_1796164049_8697"
}
```
*(أو `"action": "rejected"` / `"cancelled"` / `"missed"` / `"busy"`).*

---

## ✅ 6. خطة الاختبار المعتمدة (Test Plan)

1. **مكالمة صوتية (بدء + قبول + إنهاء):** العميل يستدعي `call/start` (`voice`) $\leftarrow$ حدث `incoming` مرة واحدة $\leftarrow$ الدعم يقبل عبر `call/token` بـ UID مختلف $\leftarrow$ حدث `accepted` مرة واحدة $\leftarrow$ `call/end` (`ended`).
2. **مكالمة فيديو (بدء + قبول + إنهاء):** `call_type: "video"` $\leftarrow$ نفس التدفق وتوليد توكن Agora للطرفين على نفس `channel_name`.
3. **الإلغاء السريع قبل استكمال البدء:** استدعاء `call/end` (`cancelled`) فور استلام `channel_name` $\leftarrow$ إغلاق المكالمة وبث `cancelled` مرة واحدة.
4. **رفض مكالمة واردة:** الطرف المستقبل يستدعي `call/end` (`rejected`) $\leftarrow$ بث `rejected` وأي محاولة لاحقة لـ `call/token` ترجع `404`.
5. **المستخدم مشغول (Busy):** محاولة بدء مكالمة جديدة أثناء وجود مكالمة جارية ترجع `409`، أو رفض الواردة بـ `reason: "busy"`.
6. **انتهاء مهلة الرنين (Timeout / Missed):** تمرير `reason: "missed"` أو انتهاء 60 ثانية بدون رد يغلق المكالمة كـ `missed` تلقائياً عند الطلب التالي.
7. **تكرار طلب الإنهاء/الإلغاء:** إرسال `call/end` مرتين متتاليتين يرجع `200 OK` بدون خطأ وبدون تكرار الحدث.
8. **اشتراك غير مصرح به في قناة خاصة:** إرسال `POST /api/broadcasting/auth` لقناة مستخدم آخر يرجع `403`، وبدون توكن يرجع `401`.
9. **محاولة الوصول لمكالمة مستخدم آخر:** مستخدم B يطلب `call/token` أو `call/end` بقناة تخص مستخدم A يرجع `403`.
