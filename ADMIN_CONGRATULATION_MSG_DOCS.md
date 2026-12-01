# توثيق تعديلات `congratulation_msg` — لوحة الأدمن (Admin APIs)

## 1. الشرح العام
تم إضافة حقل جديد باسم `congratulation_msg` من نوع `boolean` وبقيمة افتراضية `true` في جدولي `events` و `custom_event`، للتحكم في إرسال رسالة التهنئة للمدعو عند مسح رمز الـ QR (`scan_qr`):
- عندما تكون `congratulation_msg = true` (القيمة الافتراضية): يتم إرسال رسالة التهنئة تلقائياً عند مسح الـ QR.
- عندما تكون `congratulation_msg = false`: يتم تسجيل الدخول / المسح بنجاح **بدون** إرسال رسالة التهنئة.

---

## 2. شرح التعديلات (Code Changes)

| الملف | التعديل |
|---|---|
| `database/migrations/2026_12_02_000002_add_congratulation_msg_to_events_and_custom_event_tables.php` | إضافة عمود `congratulation_msg` (`boolean`, `default(true)`) لجدولي `events` و `custom_event`. |
| `app/Models/Events.php` | إضافة `congratulation_msg` إلى `$fillable` و `$attributes` (`true`) و `$casts` (`'boolean'`). |
| `app/Models/CustomEvent.php` | إضافة `congratulation_msg` إلى `$fillable` و `$attributes` (`true`) و `$casts` (`'boolean'`). |
| `app/Http/Requests/Events.php` | إضافة `'congratulation_msg' => 'sometimes\|boolean'` لقواعد `POST` و `PUT`/`PATCH`. |
| `app/Http/Requests/CustomEvent.php` | إضافة `'congratulation_msg' => ['sometimes', 'boolean']` لقواعد `POST` و `PUT`/`PATCH`. |
| `app/Http/Controllers/Admin/EventsController.php` | إرجاع `congratulation_msg` في استعلامات الجلب (`index`, `sa_events`, `closed_events`, `current_events`, `deleted_events`, `sa_closed_events`, `sa_current_events`, `sa_deleted_events`, `get_events_paginated`) وقبوله في `gteInput` (`store` / `update`). |
| `app/Http/Controllers/Admin/CustomEventController.php` | قبول `congratulation_msg` في `gteInput` (`store` / `update`)، وتقييد إرسال رسالة التهنئة في `scan_qr` بشرط `$Item?->event?->congratulation_msg`. |
| `app/Http/Controllers/Admin/EventUersController.php` | تقييد إرسال رسالة التهنئة في `scan_qr` (عبر UltraMsg أو WhatsApp Template) بشرط `$Item?->event?->congratulation_msg`. |

---

## 3. Headers المشتركة لجميع طلبات الأدمن
جميع الـ endpoints التالية تقع تحت البادئة `/admin` وتمر عبر middleware: `AuthAdmin:admin`, `Admin_Language`, `auth:sanctum`, `api_in_web`.

```http
Authorization: Bearer {admin_sanctum_token}
Accept: application/json
Content-Type: application/json
Accept-Language: ar
```
*(في حالة رفع ملفات `file`, `image`, `video`, `pdf` عند الإضافة أو التعديل يتم استخدام `Content-Type: multipart/form-data`).*

---

## 4. APIs الخاصة بالـ Events (`EventsController`)

### 4.1 جلب الأحداث (Fetch Events)
- **Endpoints**:
  - `GET /admin/events` (`index`)
  - `GET /admin/events/all_events` (`all_events`)
  - `GET /admin/events/all_current_events` (`all_current_events`)
  - `GET /admin/events/all_closed_events` (`all_closed_events`)
  - `GET /admin/events/all_deleted_events` (`all_deleted_events`)
  - `GET /admin/sa-events` (`sa_events`)
  - `GET /admin/closed-events` (`closed_events`)
  - `GET /admin/current-events` (`current_events`)
  - `GET /admin/deleted-events` (`deleted_events`)
  - `GET /admin/sa-closed-events` (`sa_closed_events`)
  - `GET /admin/sa-current-events` (`sa_current_events`)
  - `GET /admin/sa-deleted-events` (`sa_deleted_events`)
- **Query Params**:
  - `search` (اختياري، string): بحث بالعنوان أو العنوان التفصيلي أو الاسم أو رقم الجوال.
  - `country_id` (اختياري في `all_*`، integer): تصفية حسب الدولة.
  - `per_page` (اختياري في `sa-events`، integer، الافتراضي `10`).
- **Body**: لا يوجد.
- **Response (200 OK - مثال `GET /admin/events`)**:
```json
{
  "Items": {
    "current_page": 1,
    "data": [
      {
        "id": 10,
        "title": "حفل زفاف",
        "address": "الكويت",
        "file": "https://example.com/images/...",
        "user_id": 5,
        "first_name": "أحمد",
        "last_name": "محمد",
        "date": "2026-12-10",
        "time": "20:00",
        "image": null,
        "assistant_id": 2,
        "send_type": "image",
        "send_date": "2026-12-09T10:00:00.000000Z",
        "congratulation_msg": true,
        "user": { "id": 5, "name": "أحمد", "mobile": "96550000000" },
        "employee": { "id": 2, "name": "موظف" }
      }
    ]
  }
}
```

### 4.2 جلب تفاصيل حدث واحد (Show / Edit)
- **Endpoints**:
  - `GET /admin/events/{id}` (`show`)
  - `GET /admin/events/{id}/edit` (`edit`)
- **Path Params**: `id` (required, integer) — معرف الحدث.
- **Query Params**: `event_user_id` (optional, integer).
- **Body**: لا يوجد.
- **Response (200 OK)**:
```json
{
  "Item": {
    "id": 10,
    "title": "حفل زفاف",
    "congratulation_msg": true
  },
  "event_users": [],
  "event_user": null,
  "actions": null
}
```

### 4.3 إضافة حدث جديد (Add Event)
- **Endpoint**: `POST /admin/events` (`store`)
- **Params**: لا يوجد.
- **Body** (`application/json` أو `multipart/form-data`):
```json
{
  "country_id": 1,
  "title": "حفل زفاف",
  "address": "قاعة الاحتفالات",
  "showing_qr": "yes",
  "user_id": 5,
  "date": "2026-12-10",
  "time": "20:00",
  "sending_type": "new_send",
  "resend_qr": true,
  "text_color": "#000000",
  "phone_setting_id": 1,
  "congratulation_msg": false
}
```
*(ملاحظة: `congratulation_msg` اختياري، إذا لم يُرسل تكون قيمته الافتراضية `true`).*
- **Response (200 OK)**:
```json
{
  "success": "You add data success",
  "email": "employee1234@mazoom.online",
  "password": "1234567"
}
```
- **Response (422 Unprocessable Entity)**:
```json
{
  "status": false,
  "message": "Validation Error",
  "errors": {
    "congratulation_msg": ["The congratulation msg field must be true or false."]
  }
}
```

### 4.4 تعديل حدث (Edit Event)
- **Endpoints**:
  - `PUT /admin/events/{id}` أو `PATCH /admin/events/{id}`
  - `POST /admin/events/{id}`
- **Path Params**: `id` (required, integer) — معرف الحدث.
- **Body**: نفس حقول الإضافة مع إمكانية تمرير `"congratulation_msg": false` أو `true`.
- **Response (200 OK)**:
```json
{
  "success": "You update data success"
}
```

### 4.5 حذف حدث (Delete Event)
- **Endpoints**:
  - `DELETE /admin/events/{id}` (`destroy`) أو `GET /admin/events/destroy/{id}`
  - `POST /admin/events/delete_items` (حذف متعدد ناعم: `items: [10, 11]`)
  - `POST /admin/events/multi_delete` (حذف متعدد نهائي: `items: [10, 11]`)
  - `DELETE /admin/events/delete_event/{id}` (`delete_event`)
- **Response (200 OK)**:
```json
{
  "success": "You delete data success"
}
```

---

## 5. APIs الخاصة بالـ Custom Events (`CustomEventController`)

### 5.1 جلب الأحداث المخصصة (Fetch Custom Events)
- **Endpoints**:
  - `GET /admin/custom_events` (`index`)
  - `GET /admin/custom_events/deleted_custom_events` (`deleted_custom_events`)
- **Query Params**: `search` (اختياري، string).
- **Response (200 OK)**:
```json
{
  "Item": {
    "current_page": 1,
    "data": [
      {
        "id": 25,
        "title": "دعوة خاصة",
        "user_id": 5,
        "address": "الرياض",
        "date": "2026-12-15",
        "time": "19:30",
        "congratulation_msg": true,
        "user": { "id": 5, "name": "أحمد" }
      }
    ]
  }
}
```

### 5.2 جلب تفاصيل حدث مخصص (Show / Edit)
- **Endpoints**:
  - `GET /admin/custom_events/{id}` (`show`)
  - `GET /admin/custom_events/{id}/edit` (`edit`)
- **Path Params**: `id` (required, integer).
- **Response (200 OK)**:
```json
{
  "Item": {
    "id": 25,
    "title": "دعوة خاصة",
    "congratulation_msg": true
  }
}
```

### 5.3 إضافة حدث مخصص (Add Custom Event)
- **Endpoint**: `POST /admin/custom_events` (`store`)
- **Body**:
```json
{
  "title": "دعوة خاصة",
  "user_id": 5,
  "address": "الرياض",
  "date": "2026-12-15",
  "time": "19:30",
  "pdf_bottom": 50,
  "name_qr": true,
  "number_qr": true,
  "lat": 24.7136,
  "lng": 46.6753,
  "send_type": "all",
  "text_color": "#000000",
  "show_data_pdf": true,
  "pdf": "file.pdf",
  "congratulation_msg": false
}
```
- **Response (200 OK)**:
```json
{
  "success": "تم تخزين البيانات بنجاح"
}
```

### 5.4 تعديل حدث مخصص (Edit Custom Event)
- **Endpoints**:
  - `PUT /admin/custom_events/{id}` أو `PATCH /admin/custom_events/{id}`
  - `POST /admin/custom_events/{id}`
- **Path Params**: `id` (required, integer).
- **Body**: نفس الحقول أعلاه مع إمكانية تحديث `"congratulation_msg": true | false`.
- **Response (200 OK)**:
```json
{
  "success": "تم تحديث البيانات بنجاح"
}
```

### 5.5 حذف حدث مخصص (Delete Custom Event)
- **Endpoints**:
  - `DELETE /admin/custom_events/{id}` (`destroy`) أو `GET /admin/custom_events/destroy/{id}`
  - `POST /admin/custom_events/multi_delete` (`items: [25]`)
  - `DELETE /admin/custom_events/force_destroy/{id}`
  - `POST /admin/custom_events/force_multi_delete` (`items: [25]`)
- **Response (200 OK)**:
```json
{
  "success": "تم حذف البيانات بنجاح"
}
```

---

## 6. APIs مسح الـ QR (`scan_qr`)

### 6.1 مسح QR للحدث العادي (`EventUersController@scan_qr`)
- **Endpoint**: `POST /admin/scan_qr`
- **Body**:
```json
{
  "qr_id": "uuid-of-qr-code",
  "users_count": 1
}
```
- **السلوك**:
  - يتم التحقق من الطلبات غير المدفوعة وصلاحية الـ QR وعدد المدعوين المتاح.
  - يتم تسجيل الدخول وتحديث `scan = 'yes'` و `scan_at` و `scan_count`.
  - **رسالة التهنئة**: إذا كان `$Item?->event?->congratulation_msg` يساوي `true` يتم إرسال رسالة التهنئة (عبر UltraMsg إذا `send_type == "link"` أو عبر Template `wedding_data_v10_ar_new`). أما إذا كان `false` فلا يتم إرسال رسالة التهنئة.
- **Response (200 OK)**:
```json
{
  "success": "تم عمل QR Scan  بنجاح"
}
```

### 6.2 مسح QR للحدث المخصص (`CustomEventController@scan_qr`)
- **Endpoint**: `POST /admin/custom_events/scan_qr`
- **Body**:
```json
{
  "qr_id": "uuid-of-custom-event-user",
  "users_count": 1
}
```
- **السلوك**:
  - يتم التحقق من الطلبات غير المدفوعة وصلاحية الـ QR وعدد المدعوين المتاح.
  - يتم تسجيل الدخول وتحديث `scan = 'yes'` و `scan_at` و `scan_count`.
  - **رسالة التهنئة**: إذا كان `$Item?->event?->congratulation_msg` يساوي `true` يتم إرسال رسالة التهنئة عبر UltraMsg. أما إذا كان `false` فلا يتم إرسالها.
- **Response (200 OK)**:
```json
{
  "success": "تم عمل QR Scan  بنجاح"
}
```
