# توثيق دعم `all: true` في جميع Bulk APIs الخاصة بـ `event_users`

## شرح التعديل

أصبح بإمكان الفرونت إند تنفيذ العمليات الجماعية على **كل** `event_users` التابعين لمناسبة معينة (`event_id`) بدون إرسال مصفوفة `users` يدوياً، وذلك بإرسال:
- `"all": true` (أو `1`)
- `"event_id": <EVENT_ID>`
- *(اختياري)* `"status": "<STATUS>"` لتطبيق العملية فقط على مدعوين بحالة محددة (مثل `hold`، `sent`، `delivered`، `read`، `failed`، `attend`، `not-attend`).

> عند عدم إرسال `all` (أو إرسالها `false`)، تعمل جميع الـ APIs بنفس الطريقة القديمة عبر إرسال `users` array.

---

## الإعدادات العامة (Base & Headers)

- **Base URL:** `https://mazoom.online`
- **Headers:**

```http
Authorization: Bearer <TOKEN>
Accept: application/json
Content-Type: application/json
```
*(استخدم `multipart/form-data` في الـ Endpoints التي تستقبل رفع ملفات مثل `file` / `file2`)*

---

## البارامترز المشتركة للتحديد الجماعي (Bulk Params)

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `all` | `boolean` | لا | عند `true` (أو `1`) يتم جلب كل `event_users` التابعين لـ `event_id` تلقائياً |
| `event_id` | `integer` | نعم عند `all=true` | معرّف المناسبة (`exists:events,id`) |
| `status` | `string` | لا | فلتر اختياري للحالة عند استخدام `all=true` |
| `users` | `array` | نعم إذا `all != true` | مصفوفة المدعوين المحددين (تُستبدل تلقائياً عند `all=true`) |

---

## 1. إرسال دعوات (النظام الجديد / UltraMsg)

- **Endpoint:** `POST /admin/new-send-event-invitation`
- **الشرح:** يرسل دعوات لمدعوي المناسبة. عند `all=true` يجلب كل `event_users` ويملأ `id` و `users_count` تلقائياً.
- **Body (مع `all`):**

```json
{
  "all": true,
  "event_id": 2437,
  "file_type": "image",
  "new_design": true
}
```

- **باقي الحقول المطلوبة:** `file_type` (مطلوب)، `new_design` (boolean، اختياري).
- **Response (`200 OK`):** يرجّع نتيجة الإرسال (عدد الناجح والفاشل والتفاصيل).
- **Error (`400 Bad Request`):** عند فشل الـ Validation في `errors`.

---

## 2. إرسال دعوات (ميتا / الرسمي)

- **Endpoint:** `POST /admin/send_event_users`
- **الشرح:** يرسل دعوات رسمية عبر ميتا لكل `event_users` التابعين للمناسبة عند إرسال `all=true`.
- **Body (مع `all`):**

```json
{
  "all": true,
  "event_id": 2437,
  "phone_setting_id": 1,
  "type": "image"
}
```

- **باقي الحقول المطلوبة:** `phone_setting_id` (مطلوب، `exists:new_settings,id`)، `type` (اختياري: `image|video|pdf`).
- **Response (`200 OK`):** `{ "status": true, ... }` أو `{ "status": false, ... }` حسب نتيجة الإرسال والرصيد.

---

## 3. تذكير المدعوين

- **Endpoint:** `POST /admin/remember-users-to-event`
- **الشرح:** يرسل رسالة التذكير لكل مدعوي المناسبة عند إرسال `all=true`.
- **Body (مع `all`):**

```json
{
  "all": true,
  "event_id": 2437,
  "sending_type2": "old_send",
  "message2": "نذكركم بموعد المناسبة",
  "date": "2027-01-10",
  "time": "20:00",
  "phone_setting_id": 1
}
```

- **باقي الحقول:** `sending_type2` (`old_send|new_send`)، `message2`، `date`، `time`، `phone_setting_id` (مطلوبة)، `file2` (اختياري).
- **Response (`200 OK`):** نتيجة إرسال التذكير.

---

## 4. إرسال رسالة مخصصة

- **Endpoint:** `POST /admin/send-custom-message`
- **الشرح:** يرسل رسالة نصية أو مرفق (صورة/فيديو/PDF) لكل مدعوي المناسبة عند `all=true`.
- **Body (مع `all`):**

```json
{
  "all": true,
  "event_id": 2437,
  "sending_type": "old_send",
  "message": "تنويه هام بخصوص المناسبة",
  "phone_setting_id": 1,
  "type": "image"
}
```

- **باقي الحقول:** `sending_type` (`old_send|new_send`)، `message`، `phone_setting_id` (مطلوبة)، `file` (اختياري)، `type` (`image|pdf|video`).
- **Response (`200 OK`):** `{ "status": true, ... }` أو `{ "status": false, ... }`.

---

## 5. إرسال رسائل التهنئة

- **Endpoint:** `POST /admin/send-congratulation-messages`
- **الشرح:** يرسل رسالة التهنئة لكل مدعوي المناسبة عند `all=true`.
- **Body (مع `all`):**

```json
{
  "all": true,
  "event_id": 2437,
  "sending_type": "old_send",
  "phone_setting_id": 1
}
```

- **باقي الحقول المطلوبة:** `sending_type` (`old_send|new_send`)، `phone_setting_id`.
- **Response (`200 OK`):** نتيجة الإرسال.

---

## 6. إرسال قالب Utility للدعوة

- **Endpoint:** `POST /admin/send_invite_utility_msg`
- **الشرح:** يرسل قالب utility لكل مدعوي المناسبة مع ملء `id` و `count` تلقائياً من `users_count`.
- **Body (مع `all`):**

```json
{
  "all": true,
  "event_id": 2437
}
```

- **Response (`200 OK`):** نتيجة الإرسال.

---

## 7. إرسال رسالة ميديا مخصصة (مع 5 متغيرات وزرين)

- **Endpoint:** `POST /admin/send-custom-media-message` (وأيضاً `POST /admin/send-media-message`)
- **الشرح:** يرسل رسالة ميديا (صورة/فيديو/PDF) لكل مدعوي المناسبة عند `all=true` (يملأ مصفوفة IDs تلقائياً).
- **Body (`multipart/form-data` مع `all`):**

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `all` | `boolean` | نعم | `true` أو `1` |
| `event_id` | `integer` | نعم عند `all=true` | معرّف المناسبة |
| `type` | `string` | نعم | `video` أو `pdf` أو `image` |
| `param1` .. `param5` | `string` | نعم | المتغيرات الخمسة للقالب |
| `file` | `file` | نعم | ملف الميديا |

- **Response (`200 OK`):** نتيجة الإرسال.
- **Error (`400 Bad Request`):** `{ "status": false, "message": "Validation error", "errors": { ... } }`.

---

## 8. حذف المدعوين المحددين (Soft Delete / Action Delete)

- **Endpoint:** `POST /admin/delete_event_users`
- **الشرح:** يحذف كل مدعوي المناسبة (مع منطق الحذف الموجود في الدالة) عند `all=true`.
- **Body (مع `all`):**

```json
{
  "all": true,
  "event_id": 2437
}
```

- **Response (`200 OK`):** رسالة نجاح الحذف.

---

## 9. حذف نهائي للمدعوين (Force Delete)

- **Endpoint:** `POST /admin/delete_selected_event_users`
- **الشرح:** يحذف نهائياً (`forceDelete`) كل مدعوي المناسبة (بما في ذلك المحذوفين Soft Delete) عند `all=true`.
- **Body (مع `all`):**

```json
{
  "all": true,
  "event_id": 2437
}
```

- **Response (`200 OK`):** رسالة نجاح الحذف النهائي.

---

## ملخص الملفات المعدّلة

1. [EventUsersBulkResolverService.php](file:///c:/My%20Projects/Mazoum/app/Services/EventUsersBulkResolverService.php) *(جديد)*: خدمة مركزية لتحويل `all=true` + `event_id` (+ `status` اختياري) إلى `users` بالصيغة المطلوبة لكل endpoint.
2. [EventUersController.php](file:///c:/My%20Projects/Mazoum/app/Http/Controllers/Admin/EventUersController.php): ربط الخدمة في الـ 9 Endpoints وتحديث قواعد الـ Validation لاستخدام `required_unless:all,true,1`.
