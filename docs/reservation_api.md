# Admin Reservation APIs Documentation

توثيق كامل لجميع الـ APIs الخاصة بإدارة الحجوزات (`admin/reservation`) في نظام **Mazoum**.

---

## Base URL & Authentication

- **Base URL:** `https://mazoom.online/admin`
- **Access Control (الصلاحيات):** جميع الـ APIs في هذا الملف متاحة **فقط** للمستخدمين أصحاب الصلاحية `role == "admin"`. أي دور آخر (`employee`, `scan_employee`, `user`) أو مستخدم غير مسجل دخول سيستقبل `403 Forbidden` أو `401 Unauthorized`.

### Required Headers (في كل Requests)

| Header | Value | Required | Description |
| :--- | :--- | :---: | :--- |
| `Authorization` | `Bearer <ADMIN_SANCTUM_TOKEN>` | Yes | توكن الأدمن (Laravel Sanctum) |
| `Accept` | `application/json` | Yes | لاستقبال الرد بصيغة JSON |
| `Content-Type` | `application/json` | Conditional | مطلوب في طلبات `POST` / `PUT` / `PATCH` |

### Common Error Responses

#### `403 Forbidden` (غير مصرح — ليس `admin`)
```json
{
  "status": false,
  "message": "Unauthorized"
}
```

#### `422 Unprocessable Entity` (خطأ في الـ Validation)
```json
{
  "status": false,
  "message": "validation error",
  "errors": {
    "order_id": ["The order id field is required."],
    "office_rate": ["The office rate field is required when office name is present."]
  }
}
```

---

## كيف يتم حساب بيانات الحجز تلقائياً من `order_id`؟

عند إضافة (`POST /admin/reservation`) أو تعديل (`POST /admin/reservation/{id}`) حجز، يتم تمرير `order_id` فقط مع الحقول الإضافية (`employee_price`, `office_name`, `office_rate`)، ويقوم الباك-إند تلقائياً باستخراج وتخزين باقي البيانات كالتالي:

1. **من الـ Order (`orders`):**
   - `order_id` = `$order->id`
   - `user_id` = `$order->user_id`
   - `package_price` = `$order->total`
   - `mobile` = `$order->user->mobile`
2. **جلب الـ Event المطابق (`$event`):**
   - يتم البحث في جدول `events` حيث `events.user_id = $order->user_id`.
   - أولاً: يجلب أقرب Event تم إنشاؤه **قبل** وقت الطلب (`events.created_at < orders.created_at` بأحدث `created_at`).
   - إذا لم يوجد أي Event قبل وقت الطلب: يتجاهل شرط `events.created_at < orders.created_at` ويجلب أقرب Event لـ `orders.created_at` لنفس الـ `user_id`.
3. **من `$event`:**
   - `event_name` = `$event->title`
   - `event_date` = `$event->date`
   - `event_address` = `$event->address`
   - `events_count` = `$event->event_users->sum('users_count')`
   - `gender` = `$event->scan_employee->employee_gender`
   - `employee_name` = `$event->scan_employee->employee_name ?? $event->scan_employee->name`
   - `country_id` = `$event->country_id` (وعند الجلب يظهر معه `country_name` وعلاقة `country`)
4. **الحقول المحذوفة:** تم حذف `employees_count` و `image` نهائياً.

---

## 1. Get All Reservations (Index)

جلب كل الحجوزات مع Pagination (15 عنصر في الصفحة) وترتيب تنازلي حسب `id`، مع إمكانية البحث والفلترة بالدولة والتاريخ.

- **Method & URL:** `GET /admin/reservation`
- **Headers:** `Authorization`, `Accept`

### Query Params

| Param | Type | Required | Description |
| :--- | :--- | :---: | :--- |
| `search` | string | No | بحث في `employee_name`, `office_name`, `event_name`, `event_address`, `mobile` |
| `country_id` | integer | No | فلترة الحجوزات حسب الدولة |
| `date_from` | date (`Y-m-d`) | No | فلترة `event_date >= date_from` (يدعم أيضاً `from_date` أو `from`) |
| `date_to` | date (`Y-m-d`) | No | فلترة `event_date <= date_to` (يدعم أيضاً `to_date` أو `to`) |
| `page` | integer | No | رقم الصفحة (Pagination) |

### Example Request
```http
GET https://mazoom.online/admin/reservation?country_id=1&date_from=2026-12-01&date_to=2026-12-31&search=معزوم&page=1
Authorization: Bearer <TOKEN>
Accept: application/json
```

### Response `200 OK`
```json
{
  "Item": {
    "current_page": 1,
    "data": [
      {
        "id": 25,
        "order_id": 104,
        "user_id": 55,
        "event_name": "حفل زفاف أحمد",
        "event_date": "2026-12-20",
        "event_address": "قاعة المملكة - الرياض",
        "events_count": "250",
        "package_price": "1500",
        "employee_price": "200.00",
        "mobile": "966500000000",
        "gender": "male",
        "employee_name": "employee1234",
        "office_name": "مكتب النور",
        "office_rate": "10",
        "country_id": 1,
        "country_name": "السعودية",
        "status": "hold",
        "created_at": "2026-12-24T00:00:00.000000Z",
        "updated_at": "2026-12-24T00:00:00.000000Z",
        "country": {
          "id": 1,
          "name": "السعودية"
        },
        "user": {
          "id": 55,
          "name": "أحمد محمد",
          "mobile": "966500000000"
        }
      }
    ],
    "first_page_url": "https://mazoom.online/admin/reservation?page=1",
    "from": 1,
    "last_page": 1,
    "per_page": 15,
    "to": 1,
    "total": 1
  }
}
```

---

## 2. Create Reservation (Store)

إضافة حجز جديد بناءً على `order_id`.

- **Method & URL:** `POST /admin/reservation`
- **Headers:** `Authorization`, `Accept`, `Content-Type: application/json`

### Request Body

| Key | Type | Required | Validation Rules & Notes |
| :--- | :--- | :---: | :--- |
| `order_id` | integer | **Yes** | `required\|exists:orders,id` — يتم استخراج باقي البيانات تلقائياً منه |
| `employee_price` | number | **Yes** | `required\|numeric` |
| `office_name` | string | No | `nullable\|string\|max:255` |
| `office_rate` | string/number | Conditional | `nullable\|required_with:office_name` — **مطلوب** إذا كان `office_name` غير فارغ |

### Example Body
```json
{
  "order_id": 104,
  "employee_price": 200,
  "office_name": "مكتب النور",
  "office_rate": "10"
}
```

### Response `200 OK`
```json
{
  "success": "تم تخزين البيانات بنجاح",
  "Item": {
    "id": 25,
    "order_id": 104,
    "user_id": 55,
    "event_name": "حفل زفاف أحمد",
    "event_date": "2026-12-20",
    "event_address": "قاعة المملكة - الرياض",
    "events_count": 250,
    "package_price": "1500",
    "employee_price": "200.00",
    "mobile": "966500000000",
    "gender": "male",
    "employee_name": "employee1234",
    "office_name": "مكتب النور",
    "office_rate": "10",
    "country_id": 1,
    "country_name": "السعودية",
    "country": {
      "id": 1,
      "name": "السعودية"
    },
    "user": {
      "id": 55,
      "name": "أحمد محمد",
      "mobile": "966500000000"
    }
  }
}
```

---

## 3. Show Reservation

عرض تفاصيل حجز واحد بواسطة `id`.

- **Method & URL:** `GET /admin/reservation/{id}`
- **Headers:** `Authorization`, `Accept`

### Path Params

| Param | Type | Required | Description |
| :--- | :--- | :---: | :--- |
| `id` | integer | **Yes** | معرّف الحجز |

### Response `200 OK`
```json
{
  "Item": {
    "id": 25,
    "order_id": 104,
    "user_id": 55,
    "event_name": "حفل زفاف أحمد",
    "event_date": "2026-12-20",
    "event_address": "قاعة المملكة - الرياض",
    "events_count": "250",
    "package_price": "1500",
    "employee_price": "200.00",
    "mobile": "966500000000",
    "gender": "male",
    "employee_name": "employee1234",
    "office_name": "مكتب النور",
    "office_rate": "10",
    "country_id": 1,
    "country_name": "السعودية",
    "status": "hold",
    "country": {
      "id": 1,
      "name": "السعودية"
    },
    "user": {
      "id": 55,
      "name": "أحمد محمد",
      "mobile": "966500000000"
    }
  }
}
```

---

## 4. Edit Reservation (Get Data for Edit Form)

جلب بيانات الحجز لشاشة التعديل (نفس هيكل `show`).

- **Method & URL:** `GET /admin/reservation/{id}/edit`
- **Headers:** `Authorization`, `Accept`

### Path Params

| Param | Type | Required | Description |
| :--- | :--- | :---: | :--- |
| `id` | integer | **Yes** | معرّف الحجز |

### Response `200 OK`
نفس رد `Show Reservation`.

---

## 5. Update Reservation

تحديث بيانات حجز موجود، ويعيد حساب جميع الحقول المشتقة من `order_id` والـ Event المطابق.

- **Method & URL:** `POST /admin/reservation/{id}`
- **Headers:** `Authorization`, `Accept`, `Content-Type: application/json`

### Path Params

| Param | Type | Required | Description |
| :--- | :--- | :---: | :--- |
| `id` | integer | **Yes** | معرّف الحجز |

### Request Body

| Key | Type | Required | Validation Rules & Notes |
| :--- | :--- | :---: | :--- |
| `order_id` | integer | **Yes** | `required\|exists:orders,id` |
| `employee_price` | number | **Yes** | `required\|numeric` |
| `office_name` | string | No | `nullable\|string\|max:255` |
| `office_rate` | string/number | Conditional | `nullable\|required_with:office_name` |

### Response `200 OK`
```json
{
  "success": "تم تحديث البيانات بنجاح",
  "Item": {
    "id": 25,
    "order_id": 104,
    "user_id": 55,
    "event_name": "حفل زفاف أحمد",
    "event_date": "2026-12-20",
    "event_address": "قاعة المملكة - الرياض",
    "events_count": 250,
    "package_price": "1500",
    "employee_price": "250.00",
    "mobile": "966500000000",
    "gender": "male",
    "employee_name": "employee1234",
    "office_name": null,
    "office_rate": null,
    "country_id": 1,
    "country_name": "السعودية",
    "country": {
      "id": 1,
      "name": "السعودية"
    },
    "user": {
      "id": 55,
      "name": "أحمد محمد",
      "mobile": "966500000000"
    }
  }
}
```

---

## 6. Delete Reservation / Multi Delete

### حذف حجز واحد
- **Method & URL:** `DELETE /admin/reservation/{id}` أو `GET /admin/reservation/destroy/{id}`
- **Response `200 OK`:**
```json
{
  "success": "تم حذف البيانات بنجاح"
}
```

### حذف متعدد
- **Method & URL:** `POST /admin/reservation/multi_delete`
- **Body:**
```json
{
  "items": [25, 26, 27]
}
```
- **Response `200 OK`:**
```json
{
  "success": "تم حذف البيانات بنجاح"
}
```

---

## 7. Reservation Lists (Countries & Users)

جلب قائمة الدول (بدون pagination) وقائمة المستخدمين (`user_type = 'user'`) مع Pagination وبحث بالاسم أو الموبايل، لاستخدامها في شاشات الإضافة والتعديل والفلترة.

- **Method & URL:** `GET /admin/reservation/lists`
- **Headers:** `Authorization`, `Accept`

### Query Params

| Param | Type | Required | Description |
| :--- | :--- | :---: | :--- |
| `search` | string | No | بحث في `users.name` أو `users.mobile` |
| `page` | integer | No | رقم الصفحة لـ `users` (15 عنصر/صفحة) |

### Example Request
```http
GET https://mazoom.online/admin/reservation/lists?search=احمد&page=1
Authorization: Bearer <TOKEN>
Accept: application/json
```

### Response `200 OK`
```json
{
  "countries": [
    { "id": 1, "name": "السعودية" },
    { "id": 2, "name": "الكويت" }
  ],
  "users": {
    "current_page": 1,
    "data": [
      {
        "id": 55,
        "name": "أحمد محمد",
        "mobile": "966500000000"
      }
    ],
    "first_page_url": "https://mazoom.online/admin/reservation/lists?page=1",
    "from": 1,
    "last_page": 1,
    "per_page": 15,
    "to": 1,
    "total": 1
  }
}
```

---

## 8. User Orders (جلب طلبات مستخدم معين)

إرسال `user_id` للحصول على جميع الـ Orders الخاصة به لاختيار `order_id` عند إنشاء أو تعديل الحجز.

- **Method & URL:** `GET /admin/reservation/user-orders` أو `POST /admin/reservation/user-orders`
- **Headers:** `Authorization`, `Accept`

### Query Param (في حالة `GET`) أو Body (في حالة `POST`)

| Key | Type | Required | Validation |
| :--- | :--- | :---: | :--- |
| `user_id` | integer | **Yes** | `required\|exists:users,id` |

### Example Request
```http
GET https://mazoom.online/admin/reservation/user-orders?user_id=55
Authorization: Bearer <TOKEN>
Accept: application/json
```

### Response `200 OK`
```json
{
  "orders": [
    {
      "id": 104,
      "order_date": "2026-12-18T14:30:00.000000Z",
      "total": "1500",
      "operation_date": "2026-12-18",
      "type": "package"
    }
  ]
}
```

---

## 9. Reservation Financial & Salary Report

تقرير مالي وإحصائي للحجوزات يحسب الإجماليات **3 مرات**:
1. **بدون شرط** (كل الحجوزات في الفترة).
2. **للمدفوع فقط** (`orders.is_paid = 'paid'`).
3. **لغير المدفوع فقط** (`orders.is_paid = 'not_paid'`).

- **Method & URL:** `GET /admin/reservation/report`
- **Headers:** `Authorization`, `Accept`

### Query Params

| Param | Type | Required | Description |
| :--- | :--- | :---: | :--- |
| `country_id` | integer | No | فلترة التقرير على دولة محددة |
| `date_from` | date (`Y-m-d`) | No | بداية الفترة على `event_date` وحساب الرواتب (يدعم أيضاً `from_date` أو `from`) |
| `date_to` | date (`Y-m-d`) | No | نهاية الفترة على `event_date` وحساب الرواتب (يدعم أيضاً `to_date` أو `to`) |

### شرح المعادلات
- **`event_user_count`**: مجموع `events_count` للحجوزات المفلترة.
- **`package_price`**: مجموع `package_price`.
- **`scan_employee_price`**: مجموع `employee_price`.
- **`total_price_employee`**:
  - يتم حساب مجموع `final_salary` لجميع الموظفين (`employee` و `scan_employee`) خلال الفترة `[date_from, date_to]` بنفس معادلة `AttendanceController::attendance_report` (أيام الحضور + الإجازات المدفوعة بعد أول يوم عمل + الـ overtime − التأخير والانصراف المبكر).
  - إذا لم يتم الفلترة بـ `country_id`: يأخذ إجمالي رواتب الموظفين بالكامل.
  - إذا تم الفلترة بـ `country_id`: يتم ضرب إجمالي رواتب الموظفين في نسبة صافي الدولة من صافي كل الدول داخل نفس المجموعة:
    $$\text{ratio} = \frac{\sum_{\text{country}}(\text{package\_price} - \text{employee\_price})}{\sum_{\text{all}}(\text{package\_price} - \text{employee\_price})}$$
- **`final_price`**: `package_price - scan_employee_price - total_price_employee`.

### Example Request
```http
GET https://mazoom.online/admin/reservation/report?country_id=1&date_from=2026-12-01&date_to=2026-12-31
Authorization: Bearer <TOKEN>
Accept: application/json
```

### Response `200 OK`
```json
{
  "event_user_count": 1250,

  "package_price": 15000,
  "scan_employee_price": 2000,
  "total_price_employee": 3500.5,
  "final_price": 9499.5,

  "paid_package_price": 12000,
  "paid_scan_employee_price": 1500,
  "paid_total_price_employee": 3200.25,
  "paid_final_price": 7299.75,

  "not_paid_package_price": 3000,
  "not_paid_scan_employee_price": 500,
  "not_paid_total_price_employee": 300.25,
  "not_paid_final_price": 2199.75
}
```
