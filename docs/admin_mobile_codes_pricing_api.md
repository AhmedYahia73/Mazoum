# توثيق APIs أكواد الدول والباقات والتفاوضات للأدمن (Admin API)

> **Base URL:** `https://mazoom.online/admin`

---

## ملخص التعديلات (What Changed)
1. **أكواد الهاتف (`MobileCodes`)**:
   - إضافة عمود `currency_id` (مرتبط بجدول `currency`) كحقل إجباري في الإضافة والتعديل (`required|exists:currency,id`).
   - إرجاع علاقة `currency` (`id, ar_name`) في `index` و `show` و `edit`.
   - إضافة Endpoint جديد لجلب العملات للاختيار: `GET /admin/mobile_codes/currencies`.
2. **الباقات (`Pricing`)**:
   - قصر الحقول على: `en_title`, `ar_title`, `users_count` (`integer`), `price` (`array`), `description` (`array`).
   - حذف الحقول المنطقية الثمانية القديمة (`send_invitation`, `confirm_attendance`, إلخ).
   - دعم إضافة وتعديل أسعار متعددة العملات في `price`؛ وإذا كان `discount` غير موجود أو `null` يتم ضبطه تلقائياً إلى `0` وحساب `final_price = price - discount` في الباك إند.
   - دعم إرسال `price` و `description` سواء كـ JSON Array مباشر أو كـ JSON String (مثل `form-data` / `JSON.stringify`).
3. **التفاوضات (`NegotaitionController`)**:
   - إرجاع `package_price` مطابقاً لعملة المستخدم صاحب التفاوض (عبر `mobile_code -> currency_id`).
   - حذف الحقول القديمة للباقة من تفاصيل التفاوض وإضافة `package_description`.

---

## التوثيق العام للـ Headers (Authentication)
جميع مسارات `/admin/*` محمية بـ `auth:sanctum` و `AuthAdmin:admin` وتتطلب:

| Header | Required | Description |
| :--- | :---: | :--- |
| `Authorization` | نعم | `Bearer <admin_sanctum_token>` |
| `Accept` | يُفضّل | `application/json` |

---

## أولاً: أكواد الهاتف (`MobileCodesController`)

### 1. جلب العملات للاختيار (Dropdown)
- **Endpoint:** `GET /admin/mobile_codes/currencies`
- **Description:** يرجع قائمة العملات (`id, ar_name`) لاستخدامها في شاشة إضافة/تعديل كود الهاتف.

#### Response (200 OK)
```json
{
  "currencies": [
    { "id": 2, "ar_name": "درهم أماراتي" },
    { "id": 3, "ar_name": "دينــار كويتــي" },
    { "id": 4, "ar_name": "ريال سعودي" },
    { "id": 13, "ar_name": "دينــار قطري" },
    { "id": 18, "ar_name": "الجنية المصري" }
  ]
}
```

### 2. عرض جميع أكواد الهاتف
- **Endpoint:** `GET /admin/mobile_codes`

#### Response (200 OK)
```json
{
  "Item": [
    {
      "id": 228,
      "en_country_name": "Saudi Arabia",
      "ar_country_name": "السعودية",
      "country_code": "SA",
      "code": "+966",
      "currency_id": 4,
      "currency": {
        "id": 4,
        "ar_name": "ريال سعودي"
      }
    }
  ]
}
```

### 3. عرض كود محدد / بيانات التعديل
- **Endpoints:** `GET /admin/mobile_codes/{id}` أو `GET /admin/mobile_codes/{id}/edit`

#### Response (200 OK)
```json
{
  "Item": {
    "id": 228,
    "en_country_name": "Saudi Arabia",
    "ar_country_name": "السعودية",
    "country_code": "SA",
    "code": "+966",
    "currency_id": 4,
    "currency": {
      "id": 4,
      "ar_name": "ريال سعودي"
    }
  }
}
```

### 4. إضافة أو تعديل كود هاتف
- **Create:** `POST /admin/mobile_codes`
- **Update:** `PUT /admin/mobile_codes/{id}` أو `PATCH /admin/mobile_codes/{id}`

#### Body Parameters
| Field | Type | Required | Validation |
| :--- | :--- | :---: | :--- |
| `en_country_name` | string | نعم | `required` |
| `ar_country_name` | string | نعم | `required` |
| `country_code` | string | نعم | `required` |
| `code` | string | نعم | `required` |
| `currency_id` | integer | نعم | `required\|exists:currency,id` |

#### Response (200 OK)
- عند الإضافة: `{"success": "تم تخزين البيانات بنجاح"}`
- عند التعديل: `{"success": "تم تحديث البيانات بنجاح"}`

#### Response (422 Unprocessable Entity)
```json
{
  "status": false,
  "message": "validation error",
  "errors": {
    "currency_id": [
      "The currency id field is required."
    ]
  }
}
```

### 5. حذف كود هاتف (فردي / متعدد)
- **Single Delete:** `DELETE /admin/mobile_codes/{id}` أو `GET /admin/mobile_codes/destroy/{id}` -> `{"success": "تم حذف البيانات بنجاح"}`
- **Multi Delete:** `POST /admin/mobile_codes/multi_delete`
  - Body: `{"items": [1, 2]}` (`items`: `required|array`, `items.*`: `required|exists:mobile_codes,id`)

---

## ثانياً: الباقات (`PricingController`)

### 1. عرض جميع الباقات والعملات
- **Endpoint:** `GET /admin/pricing`

#### Response (200 OK)
```json
{
  "success": [
    {
      "id": 32,
      "en_title": "FormData Pkg",
      "ar_title": "باقة فورم داتا",
      "users_count": 250,
      "price": [
        {
          "currency_id": 18,
          "price": 1000,
          "discount": 150,
          "final_price": 850
        }
      ],
      "description": [
        "desc 1",
        "desc 2"
      ]
    }
  ],
  "currencies": [
    { "id": 2, "en_name": "AED", "ar_name": "درهم أماراتي" }
  ]
}
```

### 2. عرض باقة محددة / بيانات التعديل
- **Endpoints:** `GET /admin/pricing/{id}` أو `GET /admin/pricing/{id}/edit`

### 3. إضافة أو تعديل باقة (متعددة العملات)
- **Create:** `POST /admin/pricing`
- **Update:** `PUT /admin/pricing/{id}` أو `PATCH /admin/pricing/{id}`

#### Body Parameters
> يمكن إرسال `price` و `description` كـ Array مباشر (`application/json`) أو كـ JSON String (`form-data` / `x-www-form-urlencoded`).

| Field | Type | Required | Validation | Description |
| :--- | :--- | :---: | :--- | :--- |
| `en_title` | string | نعم | `required\|string` | اسم الباقة بالإنجليزية |
| `ar_title` | string | نعم | `required\|string` | اسم الباقة بالعربية |
| `users_count` | integer | نعم | `required\|integer` | عدد المستخدمين |
| `price` | array | نعم | `required\|array\|min:1` | مصفوفة الأسعار حسب العملة |
| `price.*.currency_id` | integer | نعم | `required\|exists:currency,id` | معرف العملة |
| `price.*.price` | decimal | نعم | `required\|numeric\|min:0` | السعر الأساسي |
| `price.*.discount` | decimal | لا | `nullable\|numeric\|min:0` | الخصم (الافتراضي `0` إذا لم يُرسل أو كان `null`) |
| `description` | array | نعم | `required\|array\|min:1` | مصفوفة مميزات/وصف الباقة |

#### Request Body Example (JSON)
```json
{
  "en_title": "E2E Test Package",
  "ar_title": "باقة اختبار شاملة",
  "users_count": 150,
  "price": [
    { "currency_id": 4, "price": 500, "discount": 50 },
    { "currency_id": 18, "price": 2000 }
  ],
  "description": [
    "دعم فني 24 ساعة",
    "تقارير حضور"
  ]
}
```

#### Response (200 OK)
- عند الإضافة: `{"success": "You add data success"}`
- عند التعديل: `{"success": "You update data success"}`

#### Response (422 Unprocessable Entity)
```json
{
  "status": false,
  "message": "validation error",
  "errors": {
    "users_count": ["The users count must be an integer."],
    "price.0.currency_id": ["The selected price.0.currency_id is invalid."],
    "price.0.price": ["The price.0.price must be at least 0."]
  }
}
```

### 4. حذف باقة (فردي / متعدد)
- **Single Delete:** `DELETE /admin/pricing/{id}` أو `GET /admin/pricing/destroy/{id}` -> `{"success": "You delete data success"}`
- **Multi Delete:** `POST /admin/pricing/multi_delete`
  - Body: `{"items": [1, 2]}` (`items`: `required|array`, `items.*`: `required|exists:pricing,id`)

---

## ثالثاً: التفاوضات (`NegotaitionController`)

### 1. قائمة التفاوضات الحالية / السجل
- **Active:** `GET /admin/negotation` (`pending`, `inprogress`)
- **History:** `GET /admin/negotation/history` (`approve`, `reject`)
- **شرح التعديل:** يتم استخراج `package_price` لكل طلب بناءً على `mobile_code -> currency_id` الخاص بالمستخدم صاحب الطلب.

### 2. تفاصيل تفاوض محدد
- **Endpoint:** `GET /admin/negotation/item/{id}`
- **شرح التعديل:** تم حذف الحقول الثمانية القديمة من الاستجابة وإضافة `package_description` مع إرجاع `package_price` مطابقاً لعملة المستخدم.

#### Response Keys (200 OK)
`id`, `package_id`, `package_en_name`, `package_ar_name`, `package_users_count`, `package_price`, `package_description`, `user_id`, `user_name`, `user_email`, `user_mobile`, `status`.
