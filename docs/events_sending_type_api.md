# توثيق فصل Events APIs حسب `sending_type` (`new_send` / `old_send`)

## شرح التعديل (What Changed & Why)

تم فصل جميع الـ APIs الخاصة بالـ **Events** بحيث تعمل كل مجموعة بشكل مستقل تماماً حسب قيمة `sending_type`:
- `new_send` ← عبر المسارات `/admin/events/new_send/...`
- `old_send` ← عبر المسارات `/admin/events/old_send/...`

### القواعد المطبّقة
1. **العرض والبحث (List / Show / Edit):**
   - أي طلب على `new_send` يرجّع فقط المناسبات التي `sending_type = "new_send"`.
   - أي طلب على `old_send` يرجّع فقط المناسبات التي `sending_type = "old_send"`.
   - محاولة فتح مناسبة بـ `id` تابع للنوع الآخر ترجّع `404 Not Found`.
2. **الإضافة (Create / Store):**
   - عند الإضافة على `/admin/events/new_send` يتم تعيين `sending_type = "new_send"` **تلقائياً** حتى لو لم يُرسل في الـ Body أو أُرسل بقيمة مختلفة.
   - عند الإضافة على `/admin/events/old_send` يتم تعيين `sending_type = "old_send"` **تلقائياً**.
3. **التعديل (Update):**
   - لا يمكن تعديل مناسبة إلا إذا كان `sending_type` الخاص بها مطابقاً للمسار (وإلا `404 Not Found`).
   - لا يمكن تغيير قيمة `sending_type` من خلال مسار نوعها (تُفرض تلقائياً حسب المسار).
4. **الحذف (Destroy / Delete / Multi Delete):**
   - الحذف الفردي (`destroy` / `DELETE {id}` / `delete_event/{id}`) لا يحذف إلا مناسبة من نفس النوع.
   - الحذف المتعدد (`delete_items` / `multi_delete`) لا يحذف إلا الـ IDs المطابقة للنوع ويتجاهل أي ID تابع للنوع الآخر.
5. **تغيير الحالة (Close / Current / Un-close):**
   - يعمل فقط على المناسبات المطابقة للنوع.
6. **التوافق مع المسارات القديمة (Backward Compatibility):**
   - المسارات القديمة مثل `GET /admin/events` و `GET /admin/events/{id}` لا تزال تعمل كما هي، كما تدعم تمرير Query Param اختياري `?sending_type=new_send` أو `?sending_type=old_send` للتصفية.
   - تمت إضافة حقل `sending_type` في الـ Response الخاص بجميع قوائم العرض.

---

## الإعدادات العامة (Base & Headers)

- **Base URL:** `https://mazoom.online`
- **المتغير `{type}` في كل الروابط يقبل إحدى القيمتين فقط:** `new_send` أو `old_send`
- **Headers المطلوبة في جميع الطلبات:**

```http
Authorization: Bearer <TOKEN>
Accept: application/json
Content-Type: application/json
```
*(في حالة رفع ملفات `file` / `image` / `video` / `pdf` استخدم `Content-Type: multipart/form-data`)*

---

## 1. عرض جميع المناسبات المفتوحة - الكويت (Index)

- **Endpoint:** `GET /admin/events/{type}`
- **الشرح:** يجلب المناسبات المفتوحة (`country_code = kw`, `is_open = yes`) الخاصة بالنوع المحدد فقط مع Pagination (`20` عنصر لكل صفحة).
- **URL Params:**
  - `type` (`string`, مطلوب): `new_send` أو `old_send`.
- **Query Params:**
  - `page` (`integer`, اختياري): رقم الصفحة.
  - `search` (`string`, اختياري): بحث في العنوان أو العنوان التفصيلي أو الاسم أو اسم/رقم المستخدم.
  - `date` (`date`, اختياري، `YYYY-MM-DD`): فلترة بتاريخ محدد (مثل `?date=2027-01-10`).
  - `date_from` (`date`, اختياري، `YYYY-MM-DD`): فلترة من تاريخ معين (مثل `?date_from=2027-01-01`).
  - `date_to` (`date`, اختياري، `YYYY-MM-DD`): فلترة إلى تاريخ معين (مثل `?date_to=2027-01-31`).
- **Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "Items": {
    "current_page": 1,
    "data": [
      {
        "id": 2437,
        "title": "حفل زفاف",
        "address": "الكويت",
        "file": "https://mazoom.online/images/...",
        "user_id": 150,
        "first_name": "أحمد",
        "last_name": "محمد",
        "date": "2027-01-10",
        "time": "20:00",
        "image": null,
        "assistant_id": 3117,
        "sending_type": "new_send",
        "send_type": "image",
        "template_name": null,
        "template_type": null,
        "send_date": null,
        "reminder_at": null,
        "congratulation_msg": true,
        "is_reply_voice": false,
        "employee_support_id": null
      }
    ],
    "per_page": 20,
    "total": 1
  }
}
```

---

## 2. باقي قوائم العرض المفصولة حسب النوع

جميع القوائم التالية أصبحت متاحة تحت `/admin/events/{type}/...` وتطبق نفس العزل حسب `sending_type` وتدعم فلترة التاريخ (`date`، `date_from`، `date_to` بصيغة `YYYY-MM-DD`) وتُرجع حقل `sending_type` في كل عنصر:

| Endpoint | Method | الشرح |
| :--- | :--- | :--- |
| `/admin/events/{type}/all_events` | `GET` | كل المناسبات المفتوحة (مع فلتر `country_id`, `assistant_id`, `scan_assistant_id`, `search`) |
| `/admin/events/{type}/support_events` | `GET` | المناسبات الموكلة لموظف الدعم الحالي |
| `/admin/events/{type}/all_current_events` | `GET` | كل المناسبات الجارية (`is_open = current`) |
| `/admin/events/{type}/all_closed_events` | `GET` | كل المناسبات المغلقة (`is_open = no`) |
| `/admin/events/{type}/all_deleted_events` | `GET` | كل المناسبات المحذوفة (Soft Deleted) |
| `/admin/events/{type}/sa-events` | `GET` | المناسبات المفتوحة (السعودية) |
| `/admin/events/{type}/closed-events` | `GET` | المناسبات المغلقة (الكويت) |
| `/admin/events/{type}/current-events` | `GET` | المناسبات الجارية (الكويت) |
| `/admin/events/{type}/deleted-events` | `GET` | المناسبات المحذوفة (الكويت) |
| `/admin/events/{type}/sa-closed-events` | `GET` | المناسبات المغلقة (السعودية) |
| `/admin/events/{type}/sa-current-events` | `GET` | المناسبات الجارية (السعودية) |
| `/admin/events/{type}/sa-deleted-events` | `GET` | المناسبات المحذوفة (السعودية) |

---

## 3. جلب مناسبة محددة (Show / Edit)

- **Endpoint (Show):** `GET /admin/events/{type}/{id}`
- **Endpoint (Edit):** `GET /admin/events/{type}/{id}/edit`
- **الشرح:** يجلب تفاصيل المناسبة فقط إذا كان `sending_type` الخاص بها يطابق `{type}`. لو المناسبة تابعة للنوع الآخر يرجّع `404`.
- **URL Params:**
  - `type` (`string`, مطلوب): `new_send` أو `old_send`.
  - `id` (`integer`, مطلوب): معرّف المناسبة (مثل `2437`).
- **Query Params:**
  - `event_user_id` (`integer`, اختياري): لتصفية `actions` لمدعو محدد.
- **Body:** لا يوجد.
- **Response (`200 OK`):**

```json
{
  "Item": {
    "id": 2437,
    "title": "حفل زفاف",
    "sending_type": "new_send",
    "date": "2027-01-10",
    "time": "20:00",
    "employee_support": null
  },
  "event_users": [],
  "event_user": null,
  "actions": null
}
```

- **Error (`404 Not Found`):** إذا كانت المناسبة غير موجودة أو تابعة لنوع `sending_type` آخر.

---

## 4. إضافة مناسبة جديدة (Store / Add)

- **Endpoint:** `POST /admin/events/{type}`
- **الشرح:** ينشئ مناسبة جديدة ويضيف `sending_type` **تلقائياً** بقيمة `{type}` (`new_send` أو `old_send`). لا حاجة لإرسال `sending_type` في الـ Body، ولو أُرسل بقيمة أخرى يتم استبداله تلقائياً بقيمة المسار.
- **URL Params:**
  - `type` (`string`, مطلوب): `new_send` أو `old_send`.
- **Body (`JSON` أو `multipart/form-data`):**

| الحقل | النوع | مطلوب؟ | الوصف |
| :--- | :--- | :--- | :--- |
| `country_id` | `integer` | نعم | معرّف الدولة (`exists:countries,id`) |
| `user_id` | `integer` | نعم | معرّف العميل (`exists:users,id`) |
| `title` | `string` | نعم | عنوان المناسبة |
| `address` | `string` | نعم | عنوان/مكان المناسبة |
| `showing_qr` | `mixed` | نعم | إظهار كود الـ QR |
| `date` | `date` | نعم | تاريخ المناسبة (`Y-m-d`) |
| `time` | `string` | نعم | وقت المناسبة |
| `resend_qr` | `boolean` | نعم | إعادة إرسال الـ QR |
| `text_color` | `string` | نعم | لون النص |
| `phone_setting_id` | `integer` | نعم | معرّف إعداد الرقم (`exists:new_settings,id`) |
| `is_reply_voice` | `boolean` | نعم | تفعيل الرد الصوتي |
| `sending_type` | `string` | **لا (تلقائي)** | يُفرض تلقائياً من المسار (`new_send` أو `old_send`) |
| `assistant_id` | `integer` | لا | معرّف الموظف المسؤول |
| `scan_assistant_id` | `integer` | لا | معرّف موظف السكان |
| `employee_support_id` | `integer` | لا | معرّف موظف الدعم |
| `file` / `image` / `video` / `pdf` | `file` | لا | مرفقات المناسبة |
| `send_type` | `string` | لا | `image` / `video` / `pdf` |
| `template_name` | `string` | لا | اسم التمبلت |
| `template_type` | `string` | لا | `image` / `pdf` / `video` |
| `send_date` | `datetime` | لا | موعد الإرسال |
| `reminder_at` | `datetime` | لا | موعد التذكير |
| `congratulation_msg` | `boolean` | لا | تفعيل رسالة التهنئة |

- **Response (`200 OK`):**

```json
{
  "success": "You add data success",
  "sending_type": "new_send",
  "email": "employee1234@mazoom.online",
  "password": "1234567"
}
```

- **Error (`422 Unprocessable Entity`):**

```json
{
  "status": false,
  "message": "Validation Error",
  "errors": {
    "title": ["عنوان الحدث مطلوب"]
  }
}
```

---

## 5. تعديل مناسبة (Update)

- **Endpoint:** `POST /admin/events/{type}/{id}` (ويدعم أيضاً `PUT` و `PATCH`)
- **الشرح:** يعدّل المناسبة **فقط** إذا كان `sending_type` الخاص بها يطابق `{type}`. ويمنع تغيير `sending_type` إلى النوع الآخر.
- **URL Params:**
  - `type` (`string`, مطلوب): `new_send` أو `old_send`.
  - `id` (`integer`, مطلوب): معرّف المناسبة.
- **Body (`JSON` أو `multipart/form-data`):** نفس حقول الإضافة مع:
  - `name_qr`, `number_qr`, `qr_height`, `qr_width`, `qr_x`, `qr_y`, `image_height`, `image_width` (مطلوبة في `PUT`/`PATCH`، اختيارية في `POST`).
  - `sending_type`: يُفرض تلقائياً بقيمة `{type}` ولا يمكن تغييره.
  - `deleted_image`, `deleted_video`, `deleted_file`, `deleted_pdf` (اختيارية لحذف المرفق).
- **Response (`200 OK`):**

```json
{
  "success": "You update data success",
  "sending_type": "new_send"
}
```

- **Error (`404 Not Found`):** إذا كانت المناسبة غير موجودة أو تابعة للنوع الآخر.

---

## 6. تغيير حالة المناسبة (Close / Current / Un-close)

| Endpoint | Method | الشرح |
| :--- | :--- | :--- |
| `/admin/events/{type}/close-event/{id}` | `GET` | إغلاق المناسبة (`is_open = no`) |
| `/admin/events/{type}/current-event/{id}` | `GET` | تحويل المناسبة إلى جارية (`is_open = current`) |
| `/admin/events/{type}/un-close-event/{id}` | `GET` | إعادة فتح المناسبة واستعادتها من الحذف (`is_open = yes`) |

- **Response (`200 OK`):**

```json
{
  "success": "You close event success"
}
```

- **Error (`404 Not Found`):** إذا كانت المناسبة تابعة للنوع الآخر.

---

## 7. الحذف (Delete / Destroy / Multi Delete)

### 7.1 حذف فردي (Soft Delete + حذف الرسائل المرتبطة)
- **Endpoint:** `DELETE /admin/events/{type}/{id}` أو `GET /admin/events/{type}/destroy/{id}`
- **Response (`200 OK`):**

```json
{
  "success": "You delete data success"
}
```

- **Error (`404 Not Found`):** إذا كانت المناسبة تابعة للنوع الآخر.

### 7.2 حذف نهائي مع المرفقات (Force Delete)
- **Endpoint:** `DELETE /admin/events/{type}/delete_event/{id}`
- **Response (`200 OK`):**

```json
{
  "success": "You delete event success"
}
```

- **Error (`400 Bad Request`):**

```json
{
  "errors": "event empty"
}
```
*(يرجع هذا الخطأ إذا كانت المناسبة غير موجودة أو تابعة للنوع الآخر)*

### 7.3 حذف متعدد (Soft Delete)
- **Endpoint:** `POST /admin/events/{type}/delete_items`
- **Body (JSON):**

```json
{
  "items": [2437, 2438]
}
```

- **الشرح:** يحذف فقط الـ IDs التي ينتمي سجلّها لنفس `{type}`، ويتجاهل أي ID تابع للنوع الآخر.
- **Response (`200 OK`):**

```json
{
  "success": "You delete data success"
}
```

### 7.4 حذف متعدد نهائي (Force Delete)
- **Endpoint:** `POST /admin/events/{type}/multi_delete`
- **Body (JSON):**

```json
{
  "items": [2437, 2438]
}
```

- **الشرح:** يحذف نهائياً فقط الـ IDs التي ينتمي سجلّها لنفس `{type}` مع رسائلها، ويتجاهل أي ID تابع للنوع الآخر.
- **Response (`200 OK`):**

```json
{
  "success": "You delete data success"
}
```

---

## ملخص الملفات المعدّلة في الباك إند

1. [EventSendingTypeService.php](file:///c:/My%20Projects/Mazoum/app/Services/EventSendingTypeService.php) — خدمة مركزية لتحديد النطاق وتطبيقه على الـ Queries والـ Inputs.
2. [Events.php](file:///c:/My%20Projects/Mazoum/app/Http/Requests/Events.php) — دالة `prepareForValidation()` لفرض `sending_type` تلقائياً من المسار.
3. [EventsController.php](file:///c:/My%20Projects/Mazoum/app/Http/Controllers/Admin/EventsController.php) — تطبيق العزل على العرض والإضافة والتعديل وتغيير الحالة والحذف.
4. [admin.php](file:///c:/My%20Projects/Mazoum/routes/admin.php) — إضافة مجموعتي المسارات `/admin/events/new_send/...` و `/admin/events/old_send/...`.
