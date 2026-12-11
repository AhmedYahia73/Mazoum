# Country, Time Zones & Scan / Login-User API Documentation

توثيق كامل لواجهات إدارة الدول (`Country` مع حقل `time_zone`)، وواجهة عرض المناطق الزمنية (`time_zones`)، بالإضافة إلى واجهات تسجيل دخول الضيوف (`scan_qr` و `login-user`) وإرسال رسالة التهنئة حسب التوقيت المحلي لبلد المناسبة.

---

## Base URL & Authentication

- **Admin Base URL:** `https://mazoom.online/admin`
- **Public/API Base URL:** `https://mazoom.online/api`
- **Headers المطلوبة (لـ `/admin/*` و `/api/login-user/*`):**

| Header | Value | Description |
| :--- | :--- | :--- |
| `Authorization` | `Bearer <token>` | توكن الأدمن أو المستخدم المصرح له (Sanctum Bearer Token) |
| `Accept` | `application/json` | نوع الاستجابة |
| `Content-Type` | `application/json` | عند إرسال JSON Body |

---

## 1. Time Zones API

### 1.1 Get All Time Zones

يعرض جميع المناطق الزمنية القياسية (IANA Timezones) المعتمدة في النظام (`timezone_identifiers_list`) لاستخدامها عند إنشاء أو تعديل دولة.

- **Admin Endpoint:** `GET /admin/country/time_zones`
- **API Endpoint:** `GET /api/time_zones`
- **Params:** لا يوجد.

#### Success Response (`200 OK`)

```json
{
  "time_zones": [
    "Africa/Abidjan",
    "Africa/Accra",
    "Africa/Cairo",
    "Asia/Dubai",
    "Asia/Kuwait",
    "Asia/Riyadh",
    "Europe/London",
    "UTC"
  ]
}
```

> **الشرح:**
> القيمة المختارة لحقل `time_zone` في CRUD الدول يجب أن تكون مطابقة لإحدى القيم الموجودة في هذه القائمة (يتم التحقق منها بقاعدة `timezone` في Laravel).

---

## 2. Country CRUD (`/admin/country`)

### 2.1 List Countries

جلب قائمة الدول مع دعم البحث والترقيم (`pagination` بـ 15 عنصر في الصفحة).

- **Endpoint:** `GET /admin/country`
- **Query Params:**

| Param | Type | Required | Description |
| :--- | :--- | :--- | :--- |
| `search` | string | No | البحث بالاسم (`name`) |
| `page` | integer | No | رقم الصفحة |

#### Success Response (`200 OK`)

```json
{
  "items": {
    "current_page": 1,
    "data": [
      {
        "id": 1,
        "name": "السعودية",
        "time_zone": "Asia/Riyadh",
        "status": 1,
        "created_at": "2026-12-11T13:00:00.000000Z",
        "updated_at": "2026-12-11T13:00:00.000000Z"
      }
    ],
    "per_page": 15,
    "total": 1
  }
}
```

---

### 2.2 Create Country

إضافة دولة جديدة مع تحديد المنطقة الزمنية الخاصة بها.

- **Endpoint:** `POST /admin/country`
- **Body (`application/json`):**

| Field | Type | Required | Validation / Notes |
| :--- | :--- | :--- | :--- |
| `name` | string | Yes | بحد أقصى 255 حرفاً، فريد (`unique:countries,name`) |
| `status` | boolean | Yes | `true` / `false` أو `1` / `0` |
| `time_zone` | string | Yes | يجب أن يكون منطقة زمنية صالحة (`timezone`) مثل `Asia/Riyadh` أو `Africa/Cairo` |

#### Example Request

```json
{
  "name": "السعودية",
  "status": true,
  "time_zone": "Asia/Riyadh"
}
```

#### Success Response (`200 OK`)

```json
{
  "success": "You add data success",
  "item": {
    "id": 1,
    "name": "السعودية",
    "status": true,
    "time_zone": "Asia/Riyadh",
    "created_at": "2026-12-11T13:00:00.000000Z",
    "updated_at": "2026-12-11T13:00:00.000000Z"
  }
}
```

#### Validation Error (`400 Bad Request`)

```json
{
  "errors": {
    "time_zone": [
      "The time zone must be a valid timezone."
    ]
  }
}
```

---

### 2.3 Show Country

عرض تفاصيل دولة محددة.

- **Endpoint:** `GET /admin/country/{id}`
- **Path Params:** `id` (integer, required) — معرف الدولة.

#### Success Response (`200 OK`)

```json
{
  "item": {
    "id": 1,
    "name": "السعودية",
    "time_zone": "Asia/Riyadh",
    "status": 1,
    "created_at": "2026-12-11T13:00:00.000000Z",
    "updated_at": "2026-12-11T13:00:00.000000Z"
  }
}
```

---

### 2.4 Update Country

تعديل بيانات دولة موجودة بما فيها `time_zone`.

- **Endpoint:** `PUT /admin/country/{id}` أو `PATCH /admin/country/{id}`
- **Path Params:** `id` (integer, required) — معرف الدولة.
- **Body (`application/json`):**

| Field | Type | Required | Validation / Notes |
| :--- | :--- | :--- | :--- |
| `name` | string | Yes | بحد أقصى 255 حرفاً، فريد مع استثناء السجل الحالي |
| `status` | boolean | Yes | `true` / `false` أو `1` / `0` |
| `time_zone` | string | Yes | منطقة زمنية صالحة (`timezone`) |

#### Success Response (`200 OK`)

```json
{
  "success": "You update data success",
  "item": {
    "id": 1,
    "name": "السعودية",
    "time_zone": "Asia/Riyadh",
    "status": true,
    "created_at": "2026-12-11T13:00:00.000000Z",
    "updated_at": "2026-12-11T13:05:00.000000Z"
  }
}
```

---

### 2.5 Change Country Status

تبديل حالة التفعيل (`status`) للدولة بين `true` و `false`.

- **Endpoint:** `PATCH /admin/country/change_status/{id}`
- **Path Params:** `id` (integer, required) — معرف الدولة.

#### Success Response (`200 OK`)

```json
{
  "success": "You update data success",
  "item": {
    "id": 1,
    "name": "السعودية",
    "time_zone": "Asia/Riyadh",
    "status": false
  }
}
```

---

### 2.6 Delete Country

حذف دولة (يُمنع الحذف إذا كانت مرتبطة بمناسبات `events`).

- **Endpoint:** `GET /admin/country/destroy/{id}` (أو `DELETE /admin/country/{id}`)
- **Path Params:** `id` (integer, required) — معرف الدولة.

#### Success Response (`200 OK`)

```json
{
  "success": "You delete data success"
}
```

#### Error Response (`400 Bad Request`)

```json
{
  "error": "You can not delete this item because it has related events"
}
```

---

### 2.7 Multi Delete Countries

حذف عدة دول دفعة واحدة (يتم حذف الدول التي لا ترتبط بأي مناسبات فقط).

- **Endpoint:** `POST /admin/country/multi_delete`
- **Body (`application/json`):**

| Field | Type | Required | Validation / Notes |
| :--- | :--- | :--- | :--- |
| `items` | array | Yes | مصفوفة من معرفات الدول |
| `items.*` | integer | Yes | كل معرف يجب أن يكون موجوداً في جدول `countries` |

#### Success Response (`200 OK`)

```json
{
  "success": "You delete data success"
}
```

---

## 3. QR Scan & Guest Login (رسالة التهنئة حسب التوقيت)

### آلية حساب التوقيت (`param_2`) وإرسال رسالة التهنئة

في كل من `scan_qr` و `login-user`:
1. يتم التحقق من تفعيل خيار `congratulation_msg` على المناسبة (`Events`).
2. يتم جلب المنطقة الزمنية من بلد المناسبة: `$event->country_data->time_zone`.
3. في حال عدم وجود بلد أو عدم تعيين `time_zone` صالحة، يتم الرجوع تلقائياً إلى التوقيت الافتراضي للتطبيق (`config('app.timezone')` = `Africa/Cairo`).
4. يتم حساب وقت الحضور (`param_2`) بالصيغة `h:i A` (مثال: `04:45 PM`) وفقاً لتلك المنطقة الزمنية.
5. يتم إرسال رسالة التهنئة:
   - **إذا كان `send_type === "link"`:** تُرسل رسالة نصية عبر UltraMsg تحتوي على اسم المناسبة (`param_1`) ووقت الحضور (`param_2`).
   - **في الحالات الأخرى (Meta):** يُرسل قالب `wedding_data_v10_ar_new` (اللغة `ar`) بالمعاملين `param_1` (اسم المناسبة) و `param_2` (وقت الحضور)، مع تسجيل الرسالة في `WattsChat`.

---

### 3.1 Scan QR

تسجيل دخول الضيف عبر مسح رمز الـ QR وإرسال رسالة التهنئة بالتوقيت المحلي لبلد المناسبة.

- **Endpoint:** `POST /admin/scan_qr`
- **Body (`application/json`):**

| Field | Type | Required | Validation / Notes |
| :--- | :--- | :--- | :--- |
| `qr_id` | string | Yes | UUID الخاص برمز QR (`exists:qr_code,uu_id`) |
| `users_count` | numeric | Yes | عدد الأشخاص الداخلين في هذه العملية |

#### Example Request

```json
{
  "qr_id": "550e8400-e29b-41d4-a716-446655440000",
  "users_count": 2
}
```

#### Success Response (`200 OK`)

```json
{
  "success": "تم عمل QR Scan  بنجاح"
}
```

#### Error Responses (`400 Bad Request`)

- في حال وجود أخطاء في المدخلات:
```json
{
  "errors": {
    "qr_id": [
      "The selected qr id is invalid."
    ]
  }
}
```
- في حال وجود طلبات غير مدفوعة لصاحب المناسبة:
```json
{
  "errors": "عفوا، يوجد لديك طلبات غير مدفوعة"
}
```
- في حال عدم صلاحية الـ QR أو تجاوز العدد المسموح أو الرفض:
```json
{
  "errors": "عفوا هذا QR غير متاح"
}
```

---

### 3.2 Login User (Manual Check-in)

تسجيل دخول الضيف يدوياً عبر معرف المدعو (`event_users.id`) وإرسال نفس رسالة التهنئة حسب الـ `time_zone` الخاص ببلد المناسبة.

- **Admin Endpoint:** `GET /admin/login-user/{id}`
- **API Endpoint:** `GET /api/login-user/{id}`
- **Path Params:**

| Param | Type | Required | Description |
| :--- | :--- | :--- | :--- |
| `id` | integer | Yes | معرف المدعو (`EventUsers.id`) |

- **Query Params:**

| Param | Type | Required | Validation / Notes |
| :--- | :--- | :--- | :--- |
| `users_count` | numeric | Yes | عدد الحضور المطلوب تسجيلهم (مثال: `?users_count=1`) |

#### Example Request

```http
GET https://mazoom.online/admin/login-user/84910?users_count=1
```

#### Success Response (`200 OK`)

```json
{
  "success": "تم عمل QR Scan  بنجاح"
}
```

#### Error Responses

- **Validation Error (`400 Bad Request`):**
```json
{
  "errors": {
    "users_count": [
      "The users count field is required."
    ]
  }
}
```
- **Not Found (`404 Not Found`):** إذا كان `id` غير موجود في `event_users`.
