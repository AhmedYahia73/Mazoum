# User Wallet Charge & Order Payment API Documentation

توثيق كامل لواجهات المستخدم الخاصة بـ **شحن المحفظة (`wallet_charges`)**، **عرض وسائل الدفع**، و**دفع الطلبات باستخدام المحفظة أو الإيصال (`package/payment`)**.

---

## Base URL & Authentication

- **Base URL:** `https://mazoom.online/api`
- **Middleware:** `IsUser` (`UserMiddleware`)
- **Headers المطلوبة:**

| Header | Value | Required | Description |
| :--- | :--- | :--- | :--- |
| `token` | `<user_token>` | Yes | توكن المستخدم المُرجع من `/api/login` |
| `language` | `ar` أو `en` | No | لغة الاستجابة (الافتراضي `ar`) |
| `Accept` | `application/json` | Yes | نوع الاستجابة |

---

## آلية العمل (Business Logic)

### أولاً: شحن المحفظة (`wallet_charges`)
1. يختار المستخدم وسيلة الدفع من قائمة وسائل الدفع الفعّالة (`id`, `name`).
2. يرسل المستخدم `payment_method_id` و`amount` فقط.
3. يتم تعيين `user_id` تلقائياً من المستخدم المسجّل، وتُترك `status` بقيمتها الافتراضية `pending` و`reject_reason = null`.
4. **تحديد `currency_id` تلقائياً:**
   - يتم أخذ `users.mobile_code` وإزالة أي رموز منه (مثل `+`, `-`, المسافات).
   - يتم مطابقته مع `MobileCodes.code` بعد إزالة الرموز منه أيضاً.
   - يتم تعيين `currency_id = MobileCodes.currency_id` من السجل المطابق.
   - إذا لم يتطابق كود الهاتف مع أي سجل في `MobileCodes`، يتم رفض الطلب برسالة خطأ `400`.
5. عند موافقة الأدمن (`approve`)، يزداد رصيد محفظة المستخدم تلقائياً بمقدار `amount`.

### ثانياً: الدفع بالمحفظة في الطلبات (`package/payment`)
- يتم إرسال `is_wallet` (`true` أو `false`):
  - إذا كانت `is_wallet = false`: حقل `receipt` إجباري، ويتم رفع الإيصال وإنشاء سجل دفع بحالة `pending` لمراجعة الأدمن.
  - إذا كانت `is_wallet = true`: لا يُرسل `receipt`. يتم التحقق أن `users.wallet >= orders.total`، ثم يُخصم المبلغ من المحفظة، وتُحدّث حالة الطلب والمستخدم إلى `paid` مع تحديث بيانات الاشتراك على المستخدم، ويُنشأ سجل دفع بحالة `approve`.

---

## 1. Fetch Active Payment Methods

- **Endpoint:** `GET /api/user/wallet_charges/payment_methods`
- **الوصف:** جلب قائمة وسائل الدفع الفعّالة (`status = 1`) لعرضها للمستخدم عند شحن المحفظة.
- **Params / Body:** لا يوجد.

### Success Response (`200 OK`)

```json
{
  "payment_methods": [
    {
      "id": 1,
      "name": "STC Pay"
    },
    {
      "id": 2,
      "name": "تحويل بنكي"
    }
  ]
}
```

#### Response Fields

| Field | Type | Description |
| :--- | :--- | :--- |
| `payment_methods[].id` | `integer` | معرف وسيلة الدفع |
| `payment_methods[].name` | `string` | اسم وسيلة الدفع |

---

## 2. Create Wallet Charge Request

- **Endpoint:** `POST /api/user/wallet_charges`
- **الوصف:** إنشاء طلب شحن محفظة جديد للمستخدم الحالي. يتم تحديد `user_id` و`currency_id` تلقائياً.

### Request Body (`application/json`)

| Field | Type | Required | Validation | Description |
| :--- | :--- | :--- | :--- | :--- |
| `payment_method_id` | `integer` | Yes | `required\|exists:payment_methods,id` | معرف وسيلة الدفع |
| `amount` | `number` | Yes | `required\|numeric\|gt:0` | المبلغ المطلوب شحنه (أكبر من 0) |

#### Example Request

```json
{
  "payment_method_id": 1,
  "amount": 150.50
}
```

### Success Response (`200 OK`)

```json
{
  "success": "Wallet charge request submitted successfully",
  "wallet_charge": {
    "id": 12,
    "user_id": 45,
    "user_name": "أحمد محمد",
    "user_mobile": "501234567",
    "user_mobile_code": "+966",
    "payment_method_id": 1,
    "payment_method_name": "STC Pay",
    "currency_id": 4,
    "currency_name": "SAR",
    "currency_ar_name": "ريال سعودي",
    "amount": 150.5,
    "status": "pending",
    "reject_reason": null,
    "created_at": "2026-12-11T14:20:00.000000Z"
  }
}
```

### Error Responses

#### Validation Error (`400 Bad Request`)
```json
{
  "errors": {
    "payment_method_id": ["The payment method id field is required."],
    "amount": ["The amount must be greater than 0."]
  }
}
```

#### Unresolved Currency (`400 Bad Request`)
```json
{
  "errors": "User currency could not be resolved from mobile_code."
}
```

---

## 3. Fetch My Pending Wallet Charges

- **Endpoint:** `GET /api/user/wallet_charges/pending`
- **الوصف:** جلب طلبات شحن المحفظة الخاصة بالمستخدم الحالي التي حالتها `pending` (مع Pagination: 15 عنصر في الصفحة).
- **Query Params (Optional):** `?page=1`

### Success Response (`200 OK`)

```json
{
  "pending_wallet_charges": {
    "current_page": 1,
    "data": [
      {
        "id": 12,
        "user_id": 45,
        "user_name": "أحمد محمد",
        "user_mobile": "501234567",
        "user_mobile_code": "+966",
        "payment_method_id": 1,
        "payment_method_name": "STC Pay",
        "currency_id": 4,
        "currency_name": "SAR",
        "currency_ar_name": "ريال سعودي",
        "amount": 150.5,
        "status": "pending",
        "reject_reason": null,
        "created_at": "2026-12-11T14:20:00.000000Z"
      }
    ],
    "per_page": 15,
    "total": 1
  }
}
```

---

## 4. Fetch My Wallet Charges History

- **Endpoint:** `GET /api/user/wallet_charges/history`
- **الوصف:** جلب سجل طلبات شحن المحفظة الخاصة بالمستخدم الحالي التي حالتها `approve` أو `reject` (مع Pagination: 15 عنصر في الصفحة).
- **Query Params (Optional):** `?page=1`

### Success Response (`200 OK`)

```json
{
  "history_wallet_charges": {
    "current_page": 1,
    "data": [
      {
        "id": 11,
        "user_id": 45,
        "user_name": "أحمد محمد",
        "user_mobile": "501234567",
        "user_mobile_code": "+966",
        "payment_method_id": 1,
        "payment_method_name": "STC Pay",
        "currency_id": 4,
        "currency_name": "SAR",
        "currency_ar_name": "ريال سعودي",
        "amount": 200,
        "status": "approve",
        "reject_reason": null,
        "created_at": "2026-12-10T10:00:00.000000Z"
      },
      {
        "id": 10,
        "user_id": 45,
        "user_name": "أحمد محمد",
        "user_mobile": "501234567",
        "user_mobile_code": "+966",
        "payment_method_id": 2,
        "payment_method_name": "تحويل بنكي",
        "currency_id": 4,
        "currency_name": "SAR",
        "currency_ar_name": "ريال سعودي",
        "amount": 500,
        "status": "reject",
        "reject_reason": "لم يتم استلام التحويل",
        "created_at": "2026-12-09T09:30:00.000000Z"
      }
    ],
    "per_page": 15,
    "total": 2
  }
}
```

---

## 5. Pay Order (Wallet or Receipt)

- **Endpoint:** `POST /api/user/package/payment`
- **الوصف:** دفع طلب (`Orders`) إما عبر رصيد المحفظة (`is_wallet = true`) أو برفع إيصال الدفع (`is_wallet = false`).

### Request Body (`multipart/form-data` أو `application/json`)

| Field | Type | Required | Validation | Description |
| :--- | :--- | :--- | :--- | :--- |
| `order_id` | `integer` | Yes | `required\|exists:orders,id` | معرف الطلب المراد دفعه |
| `is_wallet` | `boolean` | Yes | `required\|boolean` | `true` (أو `1`) للدفع من المحفظة، `false` (أو `0`) للدفع بالإيصال |
| `receipt` | `file / string` | Conditional | `required` إذا كانت `is_wallet = false` | صورة/ملف إيصال الدفع (لا يُرسل عند الدفع بالمحفظة) |

#### Example Request (Wallet Payment)
```json
{
  "order_id": 88,
  "is_wallet": true
}
```

#### Example Request (Receipt Payment - `multipart/form-data`)
- `order_id`: `88`
- `is_wallet`: `0`
- `receipt`: `<file>`

### Success Response (`200 OK`)

```json
{
  "success": "You pay success"
}
```

### Error Responses

#### Validation Error (`400 Bad Request`)
```json
{
  "errors": {
    "receipt": ["The receipt field is required."]
  }
}
```

#### Insufficient Wallet Balance (`400 Bad Request`)
```json
{
  "errors": "Wallet balance is insufficient"
}
```
