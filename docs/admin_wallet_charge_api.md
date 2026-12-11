# Admin Wallet Charge API Documentation

توثيق كامل لواجهات الأدمن الخاصة بإدارة طلبات **شحن المحفظة (`wallet_charges`)**: عرض الطلبات المعلقة والسجل، الموافقة أو الرفض، التعديل، والحذف.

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

## آلية العمل (Business Logic)

- **عرض الطلبات:** يتم إرجاع بيانات المستخدم (`user_name`, `user_mobile`, `user_mobile_code`)، وسيلة الدفع (`payment_method_name`)، العملة (`currency_name`, `currency_ar_name`)، المبلغ (`amount`)، الحالة (`status`)، وسبب الرفض (`reject_reason`).
- **تغيير الحالة (`changeStatus`):**
  - يُنفّذ داخل Database Transaction مع `lockForUpdate()` لمنع المعالجة المزدوجة.
  - لا يمكن تغيير حالة طلب تمّت معالجته مسبقاً (`status !== 'pending'`).
  - عند اختيار `approve`: تتم زيادة رصيد محفظة المستخدم (`users.wallet += amount`) وتُحفظ الحالة `approve`.
  - عند اختيار `reject`: حقل `reject_reason` إجباري ويُحفظ مع الحالة `reject`.
- **التعديل والحذف:** متاحان للأدمن فقط. إذا تم تعديل `amount` لطلب حالته `approve` مسبقاً، يتم تعديل محفظة المستخدم تلقائياً بالفرق.

---

## 1. Fetch Pending Wallet Charges

- **Endpoint:** `GET /admin/wallet_charges/pending`
- **الوصف:** جلب جميع طلبات شحن المحفظة التي حالتها `pending` (مع Pagination: 15 عنصر في الصفحة).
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

#### Response Fields

| Field | Type | Description |
| :--- | :--- | :--- |
| `id` | `integer` | معرف طلب الشحن |
| `user_id` | `integer \| null` | معرف المستخدم |
| `user_name` | `string \| null` | اسم المستخدم |
| `user_mobile` | `string \| null` | رقم جوال المستخدم |
| `user_mobile_code` | `string \| null` | كود دولة المستخدم |
| `payment_method_id` | `integer \| null` | معرف وسيلة الدفع |
| `payment_method_name` | `string \| null` | اسم وسيلة الدفع |
| `currency_id` | `integer \| null` | معرف العملة |
| `currency_name` | `string \| null` | اسم العملة بالإنجليزية |
| `currency_ar_name` | `string \| null` | اسم العملة بالعربية |
| `amount` | `float` | مبلغ الشحن |
| `status` | `string` | حالة الطلب (`pending`, `approve`, `reject`) |
| `reject_reason` | `string \| null` | سبب الرفض (إن وجد) |
| `created_at` | `string` | تاريخ إنشاء الطلب |

---

## 2. Fetch Wallet Charges History (`approve` & `reject`)

- **Endpoint:** `GET /admin/wallet_charges/history`
- **الوصف:** جلب جميع طلبات شحن المحفظة التي حالتها `approve` أو `reject` (مع Pagination: 15 عنصر في الصفحة).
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

## 3. Change Wallet Charge Status (`approve` / `reject`)

- **Endpoint:** `PUT /admin/wallet_charges/status/{id}`
- **Route Name:** `admin.wallet_charges.status`
- **الوصف:** قبول طلب شحن المحفظة (وإضافة المبلغ إلى `users.wallet`) أو رفضه مع إجبارية ذكر سبب الرفض.

### URL Params

| Param | Type | Required | Description |
| :--- | :--- | :--- | :--- |
| `id` | `integer` | Yes | معرف طلب الشحن |

### Request Body (`application/json`)

| Field | Type | Required | Validation | Description |
| :--- | :--- | :--- | :--- | :--- |
| `status` | `string` | Yes | `required\|in:approve,reject` | الحالة الجديدة (`approve` أو `reject`) |
| `reject_reason` | `string` | Conditional | `required_if:status,reject\|nullable\|string` | سبب الرفض (مطلوب عند `status = reject`) |

#### Example Request (Approve)
```json
{
  "status": "approve"
}
```

#### Example Request (Reject)
```json
{
  "status": "reject",
  "reject_reason": "بيانات التحويل غير مطابقة"
}
```

### Success Response (`200 OK`)

```json
{
  "success": "Wallet charge status updated successfully",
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
    "status": "approve",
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
    "reject_reason": ["The reject reason field is required when status is reject."]
  }
}
```

#### Already Processed (`400 Bad Request`)
```json
{
  "errors": "This wallet charge request has already been processed."
}
```

---

## 4. Edit Wallet Charge (Admin Only)

- **Endpoint:** `PUT /admin/wallet_charges/{id}`
- **Route Name:** `admin.wallet_charges.update`
- **الوصف:** تعديل بيانات طلب شحن المحفظة (متاح للأدمن فقط).

### URL Params

| Param | Type | Required | Description |
| :--- | :--- | :--- | :--- |
| `id` | `integer` | Yes | معرف طلب الشحن |

### Request Body (`application/json`)

| Field | Type | Required | Validation | Description |
| :--- | :--- | :--- | :--- | :--- |
| `payment_method_id` | `integer` | No | `sometimes\|exists:payment_methods,id` | معرف وسيلة الدفع |
| `currency_id` | `integer` | No | `sometimes\|exists:currency,id` | معرف العملة |
| `amount` | `number` | No | `sometimes\|numeric\|gt:0` | مبلغ الشحن |
| `reject_reason` | `string` | No | `nullable\|string` | سبب الرفض |

#### Example Request
```json
{
  "amount": 250,
  "payment_method_id": 2
}
```

### Success Response (`200 OK`)

```json
{
  "success": "Wallet charge updated successfully",
  "wallet_charge": {
    "id": 12,
    "user_id": 45,
    "user_name": "أحمد محمد",
    "user_mobile": "501234567",
    "user_mobile_code": "+966",
    "payment_method_id": 2,
    "payment_method_name": "تحويل بنكي",
    "currency_id": 4,
    "currency_name": "SAR",
    "currency_ar_name": "ريال سعودي",
    "amount": 250,
    "status": "pending",
    "reject_reason": null,
    "created_at": "2026-12-11T14:20:00.000000Z"
  }
}
```

---

## 5. Delete Wallet Charge (Admin Only)

- **Endpoint:** `DELETE /admin/wallet_charges/{id}`
- **Route Name:** `admin.wallet_charges.destroy`
- **الوصف:** حذف طلب شحن المحفظة (متاح للأدمن فقط).

### URL Params

| Param | Type | Required | Description |
| :--- | :--- | :--- | :--- |
| `id` | `integer` | Yes | معرف طلب الشحن |

### Success Response (`200 OK`)

```json
{
  "success": "Wallet charge deleted successfully"
}
```
