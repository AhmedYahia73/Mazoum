# Admin Points & Wallet API Documentation

توثيق كامل لواجهات الأدمن الخاصة بإدارة **النقاط والمحفظة (`wallet` & `points`)** للمستخدمين وإعدادات استبدال النقاط (**`RedeemPoint`**).

---

## Base URL & Authentication

- **Base URL:** `https://mazoom.online/admin`
- **Headers المطلوبة:**

| Header | Value | Description |
| :--- | :--- | :--- |
| `Authorization` | `Bearer <admin_token>` | توكن الأدمن (Sanctum Bearer Token) |
| `Accept` | `application/json` | نوع الاستجابة |
| `Content-Type` | `application/json` | عند إرسال JSON Body |

---

## 1. Redeem Points (Fetch & Upsert)

إعدادات تحويل النقاط إلى رصيد في المحفظة هي سجل إعدادات واحد (**Single Config**)، لذلك تدعم **Fetch** و **Upsert** (إنشاء إذا لم يوجد، أو تحديث إذا كان موجوداً).

### 1.1 Fetch Redeem Points Configuration

- **Endpoint:** `GET /admin/redeem_points`
- **الوصف:** جلب إعدادات استبدال النقاط الحالية مع قائمة العملات المتاحة (`currencies`).
- **Params:** لا يوجد.

#### Success Response (`200 OK`)

في حال وجود إعدادات مسبقة:

```json
{
  "Item": {
    "id": 1,
    "point": 100,
    "wallet": [
      {
        "mony": 10,
        "currency_id": 4
      },
      {
        "mony": 50,
        "currency_id": 18
      }
    ],
    "created_at": "2026-12-10T21:12:02.000000Z",
    "updated_at": "2026-12-10T21:12:02.000000Z"
  },
  "currencies": [
    {
      "id": 2,
      "en_name": "AED",
      "ar_name": "درهم أماراتي"
    },
    {
      "id": 4,
      "en_name": "SAR",
      "ar_name": "ريال سعودي"
    }
  ]
}
```

في حال عدم وجود إعدادات بعد، تكون قيمة `"Item": null`.

---

### 1.2 Upsert Redeem Points Configuration

- **Endpoint:** `POST /admin/redeem_points`
- **الوصف:** إنشاء إعدادات استبدال النقاط لأول مرة أو تحديث الإعدادات الحالية.

#### Request Body

| Field | Type | Required | Validation Rules | Description |
| :--- | :--- | :--- | :--- | :--- |
| `point` | `integer` | Yes | `required\|integer\|min:1` | عدد النقاط المطلوبة لكل وحدة استبدال |
| `wallet` | `array` (or JSON string) | Yes | `required\|array\|min:1` | مصفوفة قيم التحويل لكل عملة |
| `wallet.*.mony` | `float / numeric` | Yes | `required\|numeric\|min:0` | قيمة المبلغ المضاف للمحفظة مقابل `point` نقطة |
| `wallet.*.currency_id` | `integer` | Yes | `required\|exists:currency,id` | معرف العملة من جدول `currency` |

#### Example Request Body

```json
{
  "point": 100,
  "wallet": [
    {
      "mony": 10,
      "currency_id": 4
    },
    {
      "mony": 50,
      "currency_id": 18
    }
  ]
}
```

#### Success Response (`200 OK`)

عند الإنشاء لأول مرة:

```json
{
  "success": "You add data success",
  "Item": {
    "id": 1,
    "point": 100,
    "wallet": [
      {
        "mony": 10,
        "currency_id": 4
      },
      {
        "mony": 50,
        "currency_id": 18
      }
    ],
    "created_at": "2026-12-10T21:12:02.000000Z",
    "updated_at": "2026-12-10T21:12:02.000000Z"
  }
}
```

عند التحديث:

```json
{
  "success": "You update data success",
  "Item": {
    "id": 1,
    "point": 100,
    "wallet": [
      {
        "mony": 10,
        "currency_id": 4
      }
    ],
    "created_at": "2026-12-10T21:12:02.000000Z",
    "updated_at": "2026-12-10T21:15:00.000000Z"
  }
}
```

#### Validation Error Response (`422 Unprocessable Entity`)

```json
{
  "status": false,
  "message": "validation error",
  "errors": {
    "point": [
      "عدد النقاط يجب أن يكون 1 على الأقل"
    ],
    "wallet.0.currency_id": [
      "العملة المختارة غير موجودة"
    ]
  }
}
```

---

## 2. Users CRUD (`wallet` & `points` Fields)

تمت إضافة حقلي `wallet` (الافتراضي `0`) و `points` (الافتراضي `0`) إلى موديل `User` وجميع عمليات `UsersController` في الأدمن.

### 2.1 List Users

- **Endpoint:** `GET /admin/users`
- **Query Params:**
  - `search` (`string`, optional): البحث بالاسم أو رقم الموبايل.
  - `page` (`integer`, optional): رقم الصفحة (`paginate(20)`).
- **Response (`200 OK`):** يحتوي كل مستخدم في `Item.data` على `wallet` و `points` بالإضافة إلى باقي الحقول.

### 2.2 Show User

- **Endpoint:** `GET /admin/users/{id}`
- **Path Params:** `id` (`integer`, required) — معرف المستخدم.
- **Success Response (`200 OK`):**

```json
{
  "Item": {
    "id": 3360,
    "name": "Test Wallet User",
    "mobile": "5999123456",
    "mobile_code": "+966",
    "offer_id": null,
    "balance": null,
    "wallet": 20,
    "points": 50,
    "created_at": "2026-12-10T21:09:06.000000Z",
    "role": "user",
    "orders": [],
    "offer_name": "",
    "available": 0
  }
}
```

### 2.3 Create User

- **Endpoint:** `POST /admin/users`
- **Request Body Fields (الإضافات الجديدة):**

| Field | Type | Required | Validation Rules | Default | Description |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `name` | `string` | Yes | `required` | — | اسم المستخدم |
| `mobile` | `numeric` | Yes | `required\|numeric\|unique:users` | — | رقم الموبايل |
| `mobile_code` | `string` | Yes | `required` | — | كود الدولة |
| `password` | `string` | Yes | `required\|min:6` | — | كلمة المرور |
| `wallet` | `float / numeric` | No | `nullable\|numeric\|min:0` | `0` | رصيد المحفظة |
| `points` | `integer` | No | `nullable\|integer\|min:0` | `0` | رصيد النقاط |

- **Success Response (`200 OK`):**

```json
{
  "success": "تم تخزين البيانات بنجاح"
}
```

### 2.4 Update User

- **Endpoint:** `PUT /admin/users/{id}` (أو `PATCH`)
- **Path Params:** `id` (`integer`, required) — معرف المستخدم.
- **Request Body Fields:** نفس الحقول (مع `password` اختياري، وإذا لم يُرسل `wallet` أو `points` يتم الحفاظ على قيمهما الحالية).

#### Example Request Body

```json
{
  "name": "Test Wallet User",
  "mobile": "5999123456",
  "mobile_code": "+966",
  "wallet": 0,
  "points": 250
}
```

- **Success Response (`200 OK`):**

```json
{
  "success": "تم تحديث البيانات بنجاح"
}
```

---

## 3. ربط العملة بأكواد الدول (`MobileCodes`)

لتحديد عملة المستخدم تلقائياً عند استبدال النقاط، يجب ربط كل كود دولة في جدول `mobile_codes` بـ `currency_id` من خلال:

- **Endpoint:** `PUT /admin/mobile_codes/{id}`
- **Example Body:**

```json
{
  "en_country_name": "Saudi Arabia",
  "ar_country_name": "السعودية",
  "country_code": "SA",
  "code": "+966",
  "currency_id": 4
}
```
